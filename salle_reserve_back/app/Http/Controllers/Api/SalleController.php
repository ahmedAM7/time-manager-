<?php

namespace App\Http\Controllers\Api;


use App\Http\Controllers\Controller;
use App\Models\Salle;
use App\Models\Reservation;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SalleController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role, ['admin', 'responsable', 'enseignant'])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        $filters = Validator::make($request->query(), [
            'search' => ['sometimes', 'required', 'string', 'max:255'],
            'statut' => ['sometimes', 'required', 'in:disponible,maintenance,inactive'],
            'min_capacite' => ['sometimes', 'required', 'integer', 'min:1', 'max:4294967295'],
        ])->validate();

        $query = Salle::query();
        if (array_key_exists('search', $filters)) {
            // Treat LIKE wildcards as literal search characters in both MySQL and SQLite.
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(function ($query) use ($term) {
                $query->whereRaw("nom LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("localisation LIKE ? ESCAPE '!'", [$term]);
            });
        }
        if (array_key_exists('statut', $filters)) {
            $query->where('statut', $filters['statut']);
        }
        if (array_key_exists('min_capacite', $filters)) {
            $query->where('capacite', '>=', (int) $filters['min_capacite']);
        }

        $salles = Pagination::paginate($query->orderBy('nom')->orderBy('id'), $request);

        return response()->json([
            'message' => 'Liste des salles récupérée avec succès.',
            'salles' => $salles->items(),
            'pagination' => Pagination::metadata($salles),
        ]);
    }

public function store(Request $request)
{
    // Only ADMIN can create classrooms
    if ($request->user()->role !== 'admin') {
        return response()->json([
            'message' => 'Seul l’administrateur peut créer une salle.'
        ], 403);
    }

    // Validate classroom information
    $data = $request->validate([
        'nom' => ['required', 'string', 'max:100', 'unique:salles,nom'],
        'capacite' => ['required', 'integer', 'min:1'],
        'localisation' => ['required', 'string', 'max:255'],
        'statut' => ['required', 'in:disponible,maintenance,inactive'],
    ]);

    // Save classroom in MySQL
    $salle = Salle::create($data);

    return response()->json([
        'message' => 'Salle créée avec succès.',
        'salle' => $salle
    ], 201);
}

public function update(Request $request, Salle $salle)
{
    // Only ADMIN can modify classrooms
    if ($request->user()->role !== 'admin') {
        return response()->json([
            'message' => 'Seul l’administrateur peut modifier une salle.'
        ], 403);
    }

    // Validate submitted information
    $data = $request->validate([
        'nom' => [
            'sometimes', 'required', 'string', 'max:100',
            \Illuminate\Validation\Rule::unique('salles', 'nom')->ignore($salle->id),
        ],
        'capacite' => ['sometimes', 'required', 'integer', 'min:1'],
        'localisation' => ['sometimes', 'required', 'string', 'max:255'],
        'statut' => ['sometimes', 'required', 'in:disponible,maintenance,inactive'],
    ]);

    // Update classroom
    $salle->update($data);

    return response()->json([
        'message' => 'Salle modifiée avec succès.',
        'salle' => $salle->fresh()
    ]);
}

public function destroy(Request $request, Salle $salle)
{
    if ($request->user()->role !== 'admin') {
        return response()->json([
            'message' => 'Seul l’administrateur peut supprimer une salle.'
        ], 403);
    }

    return DB::transaction(function () use ($salle) {
        // Reservation creation also locks the classroom before inserting.
        $current = Salle::whereKey($salle->id)->lockForUpdate()->firstOrFail();

        if (Reservation::where('salle_id', $current->id)->exists()) {
            return response()->json([
                'message' => 'Cette salle ne peut pas être supprimée car elle possède un historique de réservations.'
            ], 409);
        }

        $current->delete();

        return response()->json(['message' => 'Salle supprimée avec succès.']);
    });
}

}
