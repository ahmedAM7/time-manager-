<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class StaffAccountController extends Controller
{
    private function summary(User $user): array
    {
        return $user->only(['id', 'username', 'role', 'login_enabled']);
    }

    public function index(Request $request, string $role)
    {
        $filters = $request->validate(['search' => 'sometimes|required|string|max:255']);
        $query = User::select('id', 'username', 'role', 'login_enabled')->where('role', $role);
        if (isset($filters['search'])) {
            $term = strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("username LIKE ? ESCAPE '!'", ['%'.$term.'%']);
        }
        $page = Pagination::paginate($query->orderBy('username')->orderBy('id'), $request);

        return response()->json(['comptes' => $page->getCollection()->map(fn ($user) => $this->summary($user)),
            'pagination' => Pagination::metadata($page)]);
    }

    public function store(Request $request, string $role)
    {
        $data = $request->validate([
            'username' => 'required|string|max:255|unique:users,username',
            'password' => 'required|string|min:8|max:255|confirmed',
            'role' => 'prohibited',
        ]);
        $user = new User(['username' => $data['username'], 'role' => $role, 'password' => Hash::make($data['password'])]);
        $user->must_change_password = true;
        $user->login_enabled = true;
        $user->save();

        return response()->json(['message' => 'Compte créé avec succès.', 'compte' => $this->summary($user)], 201);
    }

    // Lock and recheck the acting admin as well as the target. Two admins cannot
    // disable/delete each other simultaneously and leave no active administrator.
    private function lockedTarget(Request $request, string $role, int $id): User
    {
        $actorId = $request->user()->id;
        $users = User::whereKey([$actorId, $id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $actor = $users->get($actorId);
        abort_unless($actor && $actor->role === 'admin' && $actor->login_enabled, 403);
        $target = $users->get($id);
        abort_unless($target && $target->role === $role, 404);
        return $target;
    }

    public function update(Request $request, string $role, int $id)
    {
        return DB::transaction(function () use ($request, $role, $id) {
            $target = $this->lockedTarget($request, $role, $id);
            $data = $request->validate([
                'username' => ['required_without:login_enabled', 'string', 'max:255', Rule::unique('users')->ignore($target)],
                'login_enabled' => 'required_without:username|boolean',
                'role' => 'prohibited',
            ]);
            if (isset($data['username'])) $target->username = $data['username'];
            if (isset($data['login_enabled'])) {
                $enabled = (bool) $data['login_enabled'];
                abort_if(!$enabled && $request->user()->is($target), 409, 'Vous ne pouvez pas désactiver votre propre compte.');
                if (!$enabled && $target->login_enabled) {
                    $target->auth_version++;
                    $target->tokens()->delete();
                }
                $target->login_enabled = $enabled;
            }
            $target->save();
            return response()->json(['message' => 'Compte mis à jour.', 'compte' => $this->summary($target)]);
        }, 3);
    }

    public function destroy(Request $request, string $role, int $id)
    {
        return DB::transaction(function () use ($request, $role, $id) {
            $target = $this->lockedTarget($request, $role, $id);
            abort_if($request->user()->is($target), 409, 'Vous ne pouvez pas supprimer votre propre compte.');
            abort_if(Reservation::where('user_id', $id)->exists(), 409,
                'Ce compte possède un historique de réservations. Vous pouvez le désactiver pour conserver cet historique.');
            $target->tokens()->delete();
            $target->delete();
            return response()->json(['message' => 'Compte supprimé.']);
        }, 3);
    }
}
