<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TimetableController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'responsable', 'enseignant'], true), 403);

        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'salle_id' => ['sometimes', 'bail', 'required', 'integer', 'min:1', 'exists:salles,id'],
            'enseignant_id' => ['sometimes', 'bail', 'required', 'integer', 'min:1', 'exists:enseignants,id'],
        ]);

        // Date-only arithmetic in UTC avoids clock-change days affecting the limit.
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date'], 'UTC');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $data['end_date'], 'UTC');
        if ($start->diffInDays($end) > 61) {
            throw ValidationException::withMessages([
                'end_date' => 'La période ne peut pas dépasser 62 jours inclus.',
            ]);
        }

        $reservations = Reservation::query()
            ->select(['id', 'salle_id', 'cours_id', 'enseignant_id', 'date', 'heure_debut', 'heure_fin'])
            ->with(['salle:id,nom', 'cours:id,nom', 'enseignant:id,nom,prenom'])
            ->where('statut', 'confirmee')
            ->whereBetween('date', [$data['start_date'], $data['end_date']])
            ->when(isset($data['salle_id']), fn ($query) => $query->where('salle_id', $data['salle_id']))
            ->when(isset($data['enseignant_id']), fn ($query) => $query->where('enseignant_id', $data['enseignant_id']))
            ->orderBy('date')->orderBy('heure_debut')->orderBy('id')
            ->get()
            ->map(function (Reservation $reservation) {
                $startTime = strlen($reservation->heure_debut) === 5 ? $reservation->heure_debut.':00' : $reservation->heure_debut;
                $endTime = strlen($reservation->heure_fin) === 5 ? $reservation->heure_fin.':00' : $reservation->heure_fin;

                return [
                    'id' => $reservation->id,
                    // These are local wall times; clients must use the timezone returned below.
                    'start' => $reservation->date.'T'.$startTime,
                    'end' => $reservation->date.'T'.$endTime,
                    'salle' => $reservation->salle,
                    'cours' => $reservation->cours,
                    'enseignant' => $reservation->enseignant,
                ];
            });

        return response()->json([
            'timezone' => 'Africa/Casablanca',
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'reservations' => $reservations,
        ]);
    }
}
