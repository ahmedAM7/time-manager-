<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Salle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{

public function index(Request $request)
{
    // Get the authenticated user
    $user = $request->user();

    // Check whether the role is allowed
    if (!in_array($user->role, [
        'admin',
        'responsable',
        'enseignant'
    ])) {
        return response()->json([
            'message' => 'Accès non autorisé.'
        ], 403);
    }

    // Retrieve reservations with related information
    $reservations = Reservation::with([
        'salle',
        'cours',
        'enseignant',
        'user'
    ])
    ->orderBy('date')
    ->orderBy('heure_debut')
    ->get();

    return response()->json([
        'message' => 'Liste des réservations récupérée avec succès.',
        'reservations' => $reservations
    ]);
}

    public function store(Request $request)
    {
        // 1. Validate the incoming data
        $data = $request->validate([
            'salle_id' => 'required|exists:salles,id',
            'cours_id' => 'required|exists:cours,id',
            'enseignant_id' => 'required|exists:enseignants,id',
            'date' => 'required|date',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
        ]);



$user = $request->user();

if (!in_array($user->role, ['admin', 'responsable', 'enseignant'])) {
    return response()->json([
        'message' => 'Accès non autorisé.'
    ], 403);
}

if ($user->role === 'enseignant') {
    $isOwner = \App\Models\Enseignant::where('id', $data['enseignant_id'])
        ->where('user_id', $user->id)
        ->exists();

    if (!$isOwner) {
        return response()->json([
            'message' => 'Vous ne pouvez réserver que pour vous-même.'
        ], 403);
    }
}



        // 2. Lock the classroom while checking availability
        $reservation = DB::transaction(function () use ($data, $request) {

            Salle::whereKey($data['salle_id'])
                ->lockForUpdate()
                ->firstOrFail();

            // 3. Check for overlapping reservations
            $conflit = Reservation::where('salle_id', $data['salle_id'])
                ->where('date', $data['date'])
                ->where('statut', 'confirmee')
                ->where('heure_debut', '<', $data['heure_fin'])
                ->where('heure_fin', '>', $data['heure_debut'])
                ->exists();

            if ($conflit) {
                throw ValidationException::withMessages([
                    'salle_id' => 'Cette salle est déjà réservée pour ce créneau.'
                ]);
            }

            // 4. Create the reservation
            return Reservation::create([
                ...$data,
                'user_id' => $request->user()->id,
                'statut' => 'confirmee',
            ]);
        });

        return response()->json([
    'message' => 'Réservation créée avec succès.',
    'reservation' => $reservation,
], 201, [], JSON_UNESCAPED_UNICODE);
    }


public function update(Request $request, Reservation $reservation)
{
    // 1. Check the user's permissions
    $user = $request->user();

    if (!in_array($user->role, ['admin', 'responsable', 'enseignant'])) {
        return response()->json([
            'message' => 'Accès non autorisé.'
        ], 403);
    }

    // Teachers can only modify reservations assigned to them
    if ($user->role === 'enseignant') {
        $isOwner = $reservation->enseignant()
            ->where('user_id', $user->id)
            ->exists();

        if (!$isOwner) {
            return response()->json([
                'message' => 'Vous ne pouvez modifier que vos propres réservations.'
            ], 403);
        }
    }

    // 2. Validate the new reservation information
    $data = $request->validate([
        'salle_id' => 'required|exists:salles,id',
        'cours_id' => 'required|exists:cours,id',
        'enseignant_id' => 'required|exists:enseignants,id',
        'date' => 'required|date',
        'heure_debut' => 'required|date_format:H:i',
        'heure_fin' => 'required|date_format:H:i|after:heure_debut',
    ]);
if (
    $user->role === 'enseignant' &&
    (int) $data['enseignant_id'] !== (int) $reservation->enseignant_id
) {
    return response()->json([
        'message' => 'Vous ne pouvez pas changer l’enseignant de cette réservation.'
    ], 403);
}
    // 3. Update safely inside a database transaction
    $updated = DB::transaction(function () use ($reservation, $data) {

        // Lock the classroom to prevent simultaneous conflicting bookings
        Salle::whereKey($data['salle_id'])
            ->lockForUpdate()
            ->firstOrFail();

        // Lock and reload the reservation
        $current = Reservation::whereKey($reservation->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($current->statut !== 'confirmee') {
            throw ValidationException::withMessages([
                'reservation' => 'Une réservation annulée ne peut pas être modifiée.'
            ]);
        }

        // 4. Check for conflicts, excluding this reservation
        $conflit = Reservation::where('salle_id', $data['salle_id'])
            ->where('date', $data['date'])
            ->where('statut', 'confirmee')
            ->where('id', '!=', $current->id)
            ->where('heure_debut', '<', $data['heure_fin'])
            ->where('heure_fin', '>', $data['heure_debut'])
            ->exists();

        if ($conflit) {
            throw ValidationException::withMessages([
                'salle_id' => 'Cette salle est déjà réservée pour ce créneau.'
            ]);
        }

        // 5. Save the modifications
        $current->update($data);

        return $current;
    });

    return response()->json([
        'message' => 'Réservation modifiée avec succès.',
        'reservation' => $updated->load(['salle', 'cours', 'enseignant'])
    ]);
}

public function cancel(Request $request, Reservation $reservation)
{
    $user = $request->user();

    // Check the user's role
    if (!in_array($user->role, ['admin', 'responsable', 'enseignant'])) {
        return response()->json([
            'message' => 'Accès non autorisé.'
        ], 403);
    }

    // Cancel safely inside a transaction
    return DB::transaction(function () use ($user, $reservation) {

        // Lock the reservation while updating it
        $current = Reservation::whereKey($reservation->id)
            ->lockForUpdate()
            ->firstOrFail();

        // Teachers can cancel only their assigned reservations
        if ($user->role === 'enseignant') {
            $isOwner = $current->enseignant()
                ->where('user_id', $user->id)
                ->exists();

            if (!$isOwner) {
                return response()->json([
                    'message' => 'Vous ne pouvez annuler que vos propres réservations.'
                ], 403);
            }
        }

        // Prevent cancelling an already cancelled reservation
        if ($current->statut === 'annulee') {
            return response()->json([
                'message' => 'Cette réservation est déjà annulée.'
            ], 422);
        }

        // Change the reservation status
        $current->update([
            'statut' => 'annulee'
        ]);

        return response()->json([
            'message' => 'Réservation annulée avec succès.',
            'reservation' => $current
        ]);
    });
}

}
