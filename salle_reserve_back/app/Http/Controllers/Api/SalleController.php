<?php

namespace App\Http\Controllers\Api;


use App\Http\Controllers\Controller;
use App\Models\Salle;
use Illuminate\Http\Request;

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

        $salles = Salle::orderBy('nom')->get();

        return response()->json([
            'message' => 'Liste des salles récupérée avec succès.',
            'salles' => $salles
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
        'nom' => ['required', 'string', 'max:255', 'unique:salles,nom'],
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
            'sometimes', 'required', 'string', 'max:255',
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

}
