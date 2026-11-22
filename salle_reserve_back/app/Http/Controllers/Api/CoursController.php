<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cours;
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

        return response()->json([
            'message' => 'Liste des cours récupérée avec succès.',
            'cours' => $cours->items(),
            'pagination' => Pagination::metadata($cours),
        ]);
    }

    public function store(Request $request)
    {
        $this->requireAdmin($request);
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        return response()->json([
            'message' => 'Cours créé avec succès.',
            'cours' => Cours::create($data)->fresh(),
        ], 201);
    }

    public function update(Request $request, Cours $cours)
    {
        $this->requireAdmin($request);
        $data = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $cours->update($data);

        return response()->json([
            'message' => 'Cours modifié avec succès.',
            'cours' => $cours->fresh(),
        ]);
    }

    public function destroy(Request $request, Cours $cours)
    {
        $this->requireAdmin($request);

        return DB::transaction(function () use ($cours) {
            $current = Cours::whereKey($cours->id)->lockForUpdate()->firstOrFail();

            if (Reservation::where('cours_id', $current->id)->exists()) {
                return response()->json([
                    'message' => 'Ce cours ne peut pas être supprimé car il possède un historique de réservations.',
                ], 409);
            }

            $current->delete();

            return response()->json(['message' => 'Cours supprimé avec succès.']);
        });
    }

    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403, 'Seul l’administrateur peut modifier les cours.');
    }
}
