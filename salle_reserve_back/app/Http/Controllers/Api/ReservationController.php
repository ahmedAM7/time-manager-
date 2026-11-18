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
}
