<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\Enseignant;
use App\Models\Cours;
use App\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{

public function mine(Request $request)
{
    abort_unless($request->user()->role === 'enseignant', 403);
    return $this->index($request, true);
}

public function index(Request $request, bool $mine = false)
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

    $endDateRules = ['sometimes', 'bail', 'required', 'date_format:Y-m-d'];
    if (array_key_exists('start_date', $request->query())) {
        $endDateRules[] = 'after_or_equal:start_date';
    }
    $filters = Validator::make($request->query(), [
        'start_date' => ['sometimes', 'bail', 'required', 'date_format:Y-m-d'],
        'end_date' => $endDateRules,
        'salle_id' => ['sometimes', 'bail', 'required', 'integer', 'min:1', 'exists:salles,id'],
        'enseignant_id' => ['sometimes', 'bail', 'required', 'integer', 'min:1', 'exists:enseignants,id'],
        'statut' => ['sometimes', 'required', 'in:confirmee,annulee'],
    ])->validate();

    // Retrieve reservations with related information
    $teacherRelation = $user->role === 'enseignant'
        ? 'enseignant:id,nom,prenom,actif'
        : 'enseignant';
    $relations = [
        'salle',
        'cours',
        $teacherRelation,
    ];
    if ($user->role !== 'enseignant') {
        $relations[] = 'user';
    }
    $query = Reservation::with($relations)
    ->when($user->role === 'enseignant', fn ($query) => $query->select(['id', 'salle_id', 'cours_id', 'enseignant_id', 'date', 'heure_debut', 'heure_fin', 'statut']))
    ->when($mine, fn ($query) => $query->whereHas('enseignant', fn ($teacher) => $teacher->where('user_id', $user->id)))
    ->when(isset($filters['start_date']), fn ($query) => $query->where('date', '>=', $filters['start_date']))
    ->when(isset($filters['end_date']), fn ($query) => $query->where('date', '<=', $filters['end_date']))
    ->when(isset($filters['salle_id']), fn ($query) => $query->where('salle_id', $filters['salle_id']))
    ->when(isset($filters['enseignant_id']), fn ($query) => $query->where('enseignant_id', $filters['enseignant_id']))
    ->when(isset($filters['statut']), fn ($query) => $query->where('statut', $filters['statut']))
    ->orderBy('date')
    ->orderBy('heure_debut')
    ->orderBy('id');
    $reservations = Pagination::paginate($query, $request);

    return response()->json([
        'message' => 'Liste des réservations récupérée avec succès.',
        'reservations' => $reservations->items(),
        'pagination' => Pagination::metadata($reservations),
    ]);
}

    public function store(Request $request)
    {
        // 1. Validate the incoming data
        $data = $request->validate([
            'salle_id' => 'required|exists:salles,id',
            'cours_id' => 'required|exists:cours,id',
            'enseignant_id' => 'required|exists:enseignants,id',
            'date' => 'required|date_format:Y-m-d',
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

            $enseignant = Enseignant::whereKey($data['enseignant_id'])->lockForUpdate()->firstOrFail();
            if ($request->user()->role === 'enseignant' && (int) $enseignant->user_id !== (int) $request->user()->id) {
                abort(403, 'Vous ne pouvez réserver que pour vous-même.');
            }
            if (! $enseignant->actif) {
                throw ValidationException::withMessages([
                    'enseignant_id' => 'Un enseignant inactif ne peut pas recevoir de nouvelle réservation.',
                ]);
            }

            // Coordinate with course deletion before creating a reservation.
            Cours::whereKey($data['cours_id'])->lockForUpdate()->firstOrFail();

            $salle = Salle::whereKey($data['salle_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($salle->statut !== 'disponible') {
                throw ValidationException::withMessages([
                    'salle_id' => 'Cette salle n’est pas disponible pour une réservation.',
                ]);
            }

            $this->requireFutureStart($data['date'], $data['heure_debut'], 'heure_debut');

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

            $teacherConflict = Reservation::where('enseignant_id', $data['enseignant_id'])
                ->where('date', $data['date'])
                ->where('statut', 'confirmee')
                ->where('heure_debut', '<', $data['heure_fin'])
                ->where('heure_fin', '>', $data['heure_debut'])
                ->exists();

            if ($teacherConflict) {
                throw ValidationException::withMessages([
                    'enseignant_id' => 'Cet enseignant a déjà une réservation pour ce créneau.',
                ]);
            }

            // 4. Create the reservation
            return Reservation::create(array_merge($data, [
                'user_id' => $request->user()->id,
                'statut' => 'confirmee',
            ]));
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
        'date' => 'required|date_format:Y-m-d',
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
    $updated = DB::transaction(function () use ($reservation, $data, $user) {

        $enseignant = Enseignant::whereKey($data['enseignant_id'])->lockForUpdate()->firstOrFail();

        Cours::whereKey($data['cours_id'])->lockForUpdate()->firstOrFail();

        // Lock the classroom to prevent simultaneous conflicting bookings
        $salle = Salle::whereKey($data['salle_id'])
            ->lockForUpdate()
            ->firstOrFail();

        if ($salle->statut !== 'disponible') {
            throw ValidationException::withMessages([
                'salle_id' => 'Cette salle n’est pas disponible pour une réservation.',
            ]);
        }

        // Lock and reload the reservation
        $current = Reservation::whereKey($reservation->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($user->role === 'enseignant' && (
            (int) $current->enseignant_id !== (int) $enseignant->id ||
            (int) $enseignant->user_id !== (int) $user->id
        )) {
            abort(403, 'Vous ne pouvez modifier que vos propres réservations.');
        }

        if ((int) $current->enseignant_id !== (int) $enseignant->id && ! $enseignant->actif) {
            throw ValidationException::withMessages([
                'enseignant_id' => 'Une réservation ne peut pas être attribuée à un enseignant inactif.',
            ]);
        }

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

        $this->requireFutureStart($current->date, $current->heure_debut, 'reservation');
        $this->requireFutureStart($data['date'], $data['heure_debut'], 'heure_debut');

        $teacherConflict = Reservation::where('enseignant_id', $data['enseignant_id'])
            ->where('date', $data['date'])
            ->where('statut', 'confirmee')
            ->where('id', '!=', $current->id)
            ->where('heure_debut', '<', $data['heure_fin'])
            ->where('heure_fin', '>', $data['heure_debut'])
            ->exists();

        if ($teacherConflict) {
            throw ValidationException::withMessages([
                'enseignant_id' => 'Cet enseignant a déjà une réservation pour ce créneau.',
            ]);
        }

        // 5. Save the modifications
        $current->update($data);

        return $current;
    });

    return response()->json([
        'message' => 'Réservation modifiée avec succès.',
        'reservation' => $updated->load([
            'salle', 'cours', $user->role === 'enseignant' ? 'enseignant:id,nom,prenom,actif' : 'enseignant'
        ])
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

        $this->requireFutureStart($current->date, $current->heure_debut, 'reservation');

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

private function requireFutureStart(string $date, string $time, string $field): void
{
    $timezone = 'Africa/Casablanca';
    $time = strlen($time) === 5 ? $time.':00' : $time;
    $value = $date.' '.$time;
    $start = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $value, $timezone);

    // PHP can normalize a nonexistent local time during a clock change.
    if (! $start || $start->format('Y-m-d H:i:s') !== $value) {
        throw ValidationException::withMessages([
            $field => 'La date et l’heure de début ne sont pas valides pour le fuseau horaire Africa/Casablanca.',
        ]);
    }

    if ($start->lessThanOrEqualTo(CarbonImmutable::now($timezone))) {
        throw ValidationException::withMessages([
            $field => 'La réservation doit commencer dans le futur (heure de Casablanca).',
        ]);
    }
}

}
