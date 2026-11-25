<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CoursController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'responsable', 'enseignant'], true), 403);

        $filters = Validator::make($request->query(), [
            'search' => ['sometimes', 'required', 'string', 'max:255'],
        ])->validate();

        $query = Cours::query();
        if (array_key_exists('search', $filters)) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->whereRaw("nom LIKE ? ESCAPE '!'", [$term]);
        }

        $cours = Pagination::paginate($query->orderBy('nom')->orderBy('id'), $request);
        if ($request->user()->role === 'enseignant') {
            $ownerId = $this->activeProfile($request)->value('id');
            foreach ($cours as $course) {
                $course->can_manage = $ownerId !== null && (int) $course->enseignant_id === (int) $ownerId;
            }
        }

        return response()->json([
            'message' => 'Liste des cours récupérée avec succès.',
            'cours' => $cours->items(),
            'pagination' => Pagination::metadata($cours),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['enseignant', 'admin'], true), 403, 'Vous ne pouvez pas ajouter de cours.');
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'enseignant_id' => ['prohibited'],
        ]);

        $course = DB::transaction(function () use ($user, $data) {
            $course = new Cours($data);
            if ($user->role === 'enseignant') {
                $teacher = Enseignant::where('user_id', $user->id)->where('actif', true)->lockForUpdate()->first();
                abort_unless($teacher, 403, 'Un profil enseignant actif doit être lié à votre compte pour ajouter un cours.');
                $course->enseignant_id = $teacher->id;
            }
            $course->save();
            return $course;
        });

        return response()->json([
            'message' => 'Cours créé avec succès.',
            'cours' => $course->fresh(),
        ], 201);
    }

    public function update(Request $request, Cours $cours)
    {
        return DB::transaction(function () use ($request, $cours) {
            $current = $this->editableCourse($request, $cours);
            $data = $request->validate([
                'nom' => ['sometimes', 'required', 'string', 'max:150'],
                'description' => ['sometimes', 'nullable', 'string'],
                'enseignant_id' => ['prohibited'],
            ]);
            $current->update($data);
            return response()->json(['message' => 'Cours modifié avec succès.', 'cours' => $current->fresh()]);
        });
    }

    public function destroy(Request $request, Cours $cours)
    {
        return DB::transaction(function () use ($request, $cours) {
            $current = $this->editableCourse($request, $cours);

            if (Reservation::where('cours_id', $current->id)->exists()) {
                return response()->json([
                    'message' => 'Ce cours ne peut pas être supprimé car il possède un historique de réservations.',
                ], 409);
            }

            $current->delete();

            return response()->json(['message' => 'Cours supprimé avec succès.']);
        });
    }

    private function activeProfile(Request $request)
    {
        return Enseignant::where('user_id', $request->user()->id)->where('actif', true);
    }

    private function editableCourse(Request $request, Cours $course): Cours
    {
        $query = Cours::whereKey($course->id)->lockForUpdate();
        if ($request->user()->role === 'admin') {
            return $query->firstOrFail();
        }
        abort_unless($request->user()->role === 'enseignant', 403, 'Accès non autorisé.');
        $owner = $this->activeProfile($request)->lockForUpdate()->first();
        $current = $owner ? $query->where('enseignant_id', $owner->id)->first() : null;
        abort_unless($current, 403, 'Vous pouvez gérer uniquement vos propres cours.');
        return $current;
    }
}
