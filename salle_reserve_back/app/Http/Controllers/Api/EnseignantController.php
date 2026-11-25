<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class EnseignantController extends Controller
{
    public function myProfile(Request $request)
    {
        abort_unless($request->user()->role === 'enseignant', 403);
        return response()->json([
            'enseignant' => Enseignant::where('user_id', $request->user()->id)->first(['id', 'nom', 'prenom', 'actif']),
        ]);
    }

    public function index(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'responsable', 'enseignant'], true), 403);

        // Teachers only need names and availability; do not expose emails or account links.
        $columns = $request->user()->role === 'enseignant'
            ? ['id', 'nom', 'prenom', 'actif']
            : ['id', 'nom', 'prenom', 'email', 'user_id', 'actif'];

        $filters = Validator::make($request->query(), [
            'search' => ['sometimes', 'required', 'string', 'max:255'],
        ])->validate();

        $query = Enseignant::select($columns);
        if (array_key_exists('search', $filters)) {
            $pattern = static fn ($value) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
            $term = $pattern($filters['search']);
            $parts = preg_split('/\s+/u', trim($filters['search']), -1, PREG_SPLIT_NO_EMPTY);
            $query->where(function ($query) use ($request, $term, $parts, $pattern) {
                $query->whereRaw("nom LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("prenom LIKE ? ESCAPE '!'", [$term]);

                if ($request->user()->role !== 'enseignant') {
                    $query->orWhereRaw("email LIKE ? ESCAPE '!'", [$term]);
                }

                // Accept both "first last" and "last first" without exposing emails.
                if (count($parts) === 2) {
                    [$first, $second] = array_map($pattern, $parts);
                    $query->orWhere(function ($query) use ($first, $second) {
                        $query->whereRaw("prenom LIKE ? ESCAPE '!'", [$first])
                            ->whereRaw("nom LIKE ? ESCAPE '!'", [$second]);
                    })->orWhere(function ($query) use ($first, $second) {
                        $query->whereRaw("nom LIKE ? ESCAPE '!'", [$first])
                            ->whereRaw("prenom LIKE ? ESCAPE '!'", [$second]);
                    });
                }
            });
        }

        $enseignants = Pagination::paginate($query->orderBy('nom')->orderBy('prenom')->orderBy('id'), $request);

        return response()->json([
            'message' => 'Liste des enseignants récupérée avec succès.',
            'enseignants' => $enseignants->items(),
            'pagination' => Pagination::metadata($enseignants),
        ]);
    }

    public function store(Request $request)
    {
        $this->requireAdmin($request);
        $accountRules = $request->has('username') || $request->has('password') ? $this->accountRules() : [];
        $data = $request->validate(array_merge($this->rules(), $accountRules));
        if ($accountRules && (isset($data['user_id']) || (isset($data['actif']) && ! $data['actif']))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['username' => 'Le nouveau compte nécessite un profil actif sans compte lié.']);
        }
        $enseignant = DB::transaction(function () use ($data) {
            if (isset($data['username'])) {
                $user = $this->newTeacherAccount($data);
                $data['user_id'] = $user->id;
                unset($data['username'], $data['password']);
            }
            $enseignant = Enseignant::create($data)->fresh();
            if (! $enseignant->actif && $enseignant->user_id) {
                $this->setLoginAccess($enseignant->user_id, false);
            }
            return $enseignant;
        });

        return response()->json([
            'message' => 'Enseignant créé avec succès.',
            'enseignant' => $enseignant->fresh(),
        ], 201);
    }

    public function createAccount(Request $request, Enseignant $enseignant)
    {
        $this->requireAdmin($request);
        $data = $request->validate($this->accountRules());
        return DB::transaction(function () use ($enseignant, $data) {
            $current = Enseignant::whereKey($enseignant->id)->lockForUpdate()->firstOrFail();
            if ($current->user_id || ! $current->actif) {
                return response()->json(['message' => 'Le profil doit être actif et ne pas avoir de compte lié.'], 409);
            }
            $user = $this->newTeacherAccount($data);
            $current->update(['user_id' => $user->id]);
            return response()->json(['message' => 'Compte de connexion créé avec succès.', 'enseignant' => $current->fresh()], 201);
        });
    }

    private function accountRules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ];
    }

    private function newTeacherAccount(array $data): User
    {
        $user = new User();
        $user->username = $data['username'];
        $user->password = Hash::make($data['password']);
        $user->role = 'enseignant';
        $user->must_change_password = true;
        $user->save();
        return $user;
    }

    public function update(Request $request, Enseignant $enseignant)
    {
        $this->requireAdmin($request);
        $data = $request->validate($this->rules($enseignant));

        return DB::transaction(function () use ($enseignant, $data) {
            $current = Enseignant::whereKey($enseignant->id)->lockForUpdate()->firstOrFail();
            // Reassigning an account would transfer ownership of existing reservations.
            if (array_key_exists('user_id', $data)
                && (string) ($data['user_id'] ?? '') !== (string) ($current->user_id ?? '')
                && Reservation::where('enseignant_id', $current->id)->exists()) {
                return response()->json([
                    'message' => 'Le compte ne peut pas être modifié car cet enseignant possède un historique de réservations.',
                ], 409);
            }

            $newActive = array_key_exists('actif', $data) ? (bool) $data['actif'] : $current->actif;
            if (array_key_exists('user_id', $data)
                && (string) ($data['user_id'] ?? '') !== (string) ($current->user_id ?? '')
                && (! $current->actif || ! $newActive)) {
                return response()->json([
                    'message' => 'Le compte ne peut pas être modifié pendant la désactivation. Réactivez d’abord le profil.',
                ], 409);
            }

            $activeChanged = $current->actif !== $newActive;
            $current->update($data);

            if ($activeChanged && $current->user_id) {
                $this->setLoginAccess($current->user_id, $newActive);
            }

            return response()->json([
                'message' => 'Enseignant modifié avec succès.',
                'enseignant' => $current->fresh(),
            ]);
        });
    }

    public function destroy(Request $request, Enseignant $enseignant)
    {
        $this->requireAdmin($request);

        return DB::transaction(function () use ($enseignant) {
            $current = Enseignant::whereKey($enseignant->id)->lockForUpdate()->firstOrFail();
            if (Reservation::where('enseignant_id', $current->id)->exists()) {
                return response()->json([
                    'message' => 'Cet enseignant ne peut pas être supprimé car il possède un historique de réservations. Vous pouvez le désactiver.',
                ], 409);
            }

            // Deleting the profile must not leave its former teacher able to sign in.
            if ($current->user_id && $current->actif) {
                $this->setLoginAccess($current->user_id, false);
            }
            $current->delete();

            return response()->json(['message' => 'Enseignant supprimé avec succès.']);
        });
    }

    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403, 'Seul l’administrateur peut modifier les enseignants.');
    }

    private function setLoginAccess(int $userId, bool $enabled): void
    {
        // Never affect an admin or planning account, even if old data linked it incorrectly.
        $user = User::whereKey($userId)->where('role', 'enseignant')->lockForUpdate()->first();
        if (! $user) {
            return;
        }

        $user->login_enabled = $enabled;
        if (! $enabled) {
            $user->auth_version++;
            $user->tokens()->delete();
        }
        $user->save();
    }

    private function rules(?Enseignant $enseignant = null): array
    {
        $presence = $enseignant ? 'sometimes' : 'required';

        return [
            'nom' => [$presence, 'required', 'string', 'max:100'],
            'prenom' => [$presence, 'required', 'string', 'max:100'],
            'email' => [$presence, 'required', 'email', 'max:255', Rule::unique('enseignants', 'email')->ignore($enseignant?->id)],
            'user_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('role', 'enseignant'), Rule::unique('enseignants', 'user_id')->ignore($enseignant?->id)],
            'actif' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
