<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ReservationValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private Salle $room;
    private Salle $otherRoom;
    private Cours $course;
    private Enseignant $teacher;
    private Enseignant $otherTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-21 09:30:00', 'UTC'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-21 09:30:00', 'UTC'));
        $this->manager = User::factory()->create(['role' => 'responsable']);
        $this->withToken($this->manager->createToken('test')->plainTextToken);
        $this->room = Salle::create(['nom' => 'A1', 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
        $this->otherRoom = Salle::create(['nom' => 'B1', 'capacite' => 30, 'localisation' => 'B', 'statut' => 'disponible']);
        $this->course = Cours::create(['nom' => 'Math']);
        $this->teacher = Enseignant::create(['nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com'])->fresh();
        $this->otherTeacher = Enseignant::create(['nom' => 'Smith', 'prenom' => 'Alex', 'email' => 'alex@example.com'])->fresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'salle_id' => $this->room->id,
            'cours_id' => $this->course->id,
            'enseignant_id' => $this->teacher->id,
            'date' => '2027-03-12',
            'heure_debut' => '09:00',
            'heure_fin' => '10:00',
        ], $overrides);
    }

    private function reservation(array $overrides = []): Reservation
    {
        return Reservation::create(array_merge($this->data(), [
            'user_id' => $this->manager->id,
            'statut' => 'confirmee',
        ], $overrides));
    }

    /** @dataProvider unavailableStatuses */
    public function test_cannot_create_or_update_into_an_unavailable_room(string $status): void
    {
        $existing = $this->reservation();
        $this->otherRoom->update(['statut' => $status]);
        $data = $this->data(['salle_id' => $this->otherRoom->id, 'date' => '2027-03-13']);

        $this->postJson('/api/reservations', $data)->assertUnprocessable()->assertJsonValidationErrors('salle_id');
        $this->putJson('/api/reservations/'.$existing->id, $data)->assertUnprocessable()->assertJsonValidationErrors('salle_id');
        $this->assertDatabaseHas('reservations', ['id' => $existing->id, 'salle_id' => $this->room->id]);
        $this->assertDatabaseCount('reservations', 1);
    }

    public static function unavailableStatuses(): array
    {
        return [['maintenance'], ['inactive']];
    }

    /** @dataProvider overlaps */
    public function test_teacher_cannot_be_double_booked_in_different_rooms(string $start, string $end): void
    {
        $this->reservation();
        $this->postJson('/api/reservations', $this->data([
            'salle_id' => $this->otherRoom->id, 'heure_debut' => $start, 'heure_fin' => $end,
        ]))->assertUnprocessable()->assertJsonValidationErrors('enseignant_id');
        $this->assertDatabaseCount('reservations', 1);
    }

    public static function overlaps(): array
    {
        return [
            'overlap at beginning' => ['08:30', '09:30'],
            'overlap at end' => ['09:30', '10:30'],
            'inside existing' => ['09:15', '09:45'],
            'contains existing' => ['08:30', '10:30'],
            'exactly the same' => ['09:00', '10:00'],
        ];
    }

    public function test_update_cannot_move_a_reservation_into_teacher_conflict(): void
    {
        $this->reservation();
        $other = $this->reservation([
            'salle_id' => $this->otherRoom->id, 'enseignant_id' => $this->otherTeacher->id,
            'date' => '2027-03-13',
        ]);
        $this->putJson('/api/reservations/'.$other->id, $this->data([
            'salle_id' => $this->otherRoom->id, 'heure_debut' => '09:30', 'heure_fin' => '10:30',
        ]))->assertUnprocessable()->assertJsonValidationErrors('enseignant_id');
        $this->assertDatabaseHas('reservations', [
            'id' => $other->id, 'enseignant_id' => $this->otherTeacher->id, 'date' => '2027-03-13',
        ]);
    }

    public function test_same_room_conflicts_are_still_rejected_for_different_teachers(): void
    {
        $this->reservation();
        $this->postJson('/api/reservations', $this->data(['enseignant_id' => $this->otherTeacher->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('salle_id');
    }

    public function test_adjacent_slots_and_same_time_on_another_day_are_allowed(): void
    {
        $this->reservation();
        $this->postJson('/api/reservations', $this->data([
            'salle_id' => $this->otherRoom->id, 'heure_debut' => '10:00', 'heure_fin' => '11:00',
        ]))->assertCreated();
        $this->postJson('/api/reservations', $this->data(['date' => '2027-03-13']))->assertCreated();
    }

    public function test_cancelled_reservations_release_room_and_teacher_slots(): void
    {
        $existing = $this->reservation();
        $this->patchJson('/api/reservations/'.$existing->id.'/cancel')->assertOk();
        $this->postJson('/api/reservations', $this->data())->assertCreated();
        $this->assertDatabaseHas('reservations', ['id' => $existing->id, 'statut' => 'annulee']);
    }

    public function test_update_does_not_conflict_with_the_reservation_itself(): void
    {
        $existing = $this->reservation();
        $this->putJson('/api/reservations/'.$existing->id, $this->data())->assertOk();
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_non_overlapping_room_and_teacher_can_be_booked(): void
    {
        $this->reservation();
        $this->postJson('/api/reservations', $this->data([
            'salle_id' => $this->otherRoom->id, 'enseignant_id' => $this->otherTeacher->id,
        ]))->assertCreated();
    }

    /** @dataProvider pastStartTimes */
    public function test_creation_rejects_starts_that_are_not_in_the_future_in_casablanca(string $date, string $start, string $end): void
    {
        $this->postJson('/api/reservations', $this->data([
            'date' => $date, 'heure_debut' => $start, 'heure_fin' => $end,
        ]))->assertUnprocessable()->assertJsonValidationErrors('heure_debut');
        $this->assertDatabaseCount('reservations', 0);
    }

    public static function pastStartTimes(): array
    {
        // At 09:30 UTC on this date it is 10:30 in Casablanca.
        return [
            'previous day' => ['2026-11-20', '10:30', '11:30'],
            'earlier today' => ['2026-11-21', '10:00', '11:00'],
            'exactly now' => ['2026-11-21', '10:30', '11:30'],
        ];
    }

    public function test_creation_allows_later_today_and_future_dates_in_casablanca(): void
    {
        $this->postJson('/api/reservations', $this->data([
            'date' => '2026-11-21', 'heure_debut' => '10:31', 'heure_fin' => '11:30',
        ]))->assertCreated();
        $this->postJson('/api/reservations', $this->data([
            'date' => '2026-11-22', 'heure_debut' => '09:00', 'heure_fin' => '10:00',
        ]))->assertCreated();
    }

    public function test_started_or_past_reservations_cannot_be_modified_or_cancelled_but_remain_visible(): void
    {
        $past = $this->reservation(['date' => '2026-11-20']);
        $started = $this->reservation(['date' => '2026-11-21', 'heure_debut' => '10:00', 'heure_fin' => '11:00']);
        foreach ([$past, $started] as $reservation) {
            $this->putJson('/api/reservations/'.$reservation->id, $this->data())
                ->assertUnprocessable()->assertJsonValidationErrors('reservation');
            $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')
                ->assertUnprocessable()->assertJsonValidationErrors('reservation');
            $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'statut' => 'confirmee']);
        }
        $this->getJson('/api/reservations')->assertOk()->assertJsonCount(2, 'reservations');
    }

    public function test_future_reservation_cannot_be_rescheduled_to_the_past(): void
    {
        $future = $this->reservation();
        $this->putJson('/api/reservations/'.$future->id, $this->data([
            'date' => '2026-11-21', 'heure_debut' => '09:00', 'heure_fin' => '10:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('heure_debut');
        $this->assertDatabaseHas('reservations', ['id' => $future->id, 'date' => '2027-03-12']);
    }

    public function test_admin_can_read_but_cannot_create_update_or_cancel_even_a_legacy_booking_they_created(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reservation = $this->reservation(['user_id' => $admin->id]);
        $this->withToken($admin->createToken('test')->plainTextToken);
        $this->getJson('/api/reservations')->assertOk()->assertJsonPath('reservations.0.id', $reservation->id);
        $data = $this->data(['date' => '2027-03-13']);
        $this->postJson('/api/reservations', $data)->assertForbidden();
        $this->putJson('/api/reservations/'.$reservation->id, $data)->assertForbidden();
        $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')->assertForbidden();
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'date' => '2027-03-12', 'statut' => 'confirmee']);
    }

    public function test_a_responsable_can_update_and_cancel_another_users_future_reservation(): void
    {
        $reservation = $this->reservation();
        $manager = User::factory()->create(['role' => 'responsable']);
        Auth::forgetGuards();
        $this->withToken($manager->createToken('test')->plainTextToken)
            ->putJson('/api/reservations/'.$reservation->id, $this->data(['date' => '2027-03-13']))->assertOk();
        $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')->assertOk();
    }

    public function test_a_teacher_cannot_modify_or_cancel_another_teachers_reservation(): void
    {
        $reservation = $this->reservation();
        $account = User::factory()->create(['role' => 'enseignant']);
        $this->otherTeacher->update(['user_id' => $account->id]);
        Auth::forgetGuards();
        $this->withToken($account->createToken('test')->plainTextToken)
            ->putJson('/api/reservations/'.$reservation->id, $this->data())->assertForbidden();
        $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')->assertForbidden();
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'statut' => 'confirmee']);
    }

    public function test_a_teacher_can_create_update_and_cancel_their_own_future_reservation(): void
    {
        $account = User::factory()->create(['role' => 'enseignant']);
        $this->teacher->update(['user_id' => $account->id]);
        Auth::forgetGuards();
        $this->withToken($account->createToken('test')->plainTextToken);
        $id = $this->postJson('/api/reservations', $this->data())->assertCreated()->json('reservation.id');
        $this->putJson('/api/reservations/'.$id, $this->data(['date' => '2027-03-13']))->assertOk();
        $this->patchJson('/api/reservations/'.$id.'/cancel')->assertOk();
    }

    public function test_cancellation_at_exact_start_time_is_rejected(): void
    {
        $reservation = $this->reservation(['date' => '2026-11-21', 'heure_debut' => '10:30', 'heure_fin' => '11:30']);
        $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')
            ->assertUnprocessable()->assertJsonValidationErrors('reservation');
    }

    public function test_guests_cannot_access_or_change_reservations(): void
    {
        $reservation = $this->reservation();
        $this->withHeaders(['Authorization' => '']);
        Auth::forgetGuards();
        $this->getJson('/api/reservations')->assertUnauthorized();
        $this->postJson('/api/reservations', $this->data())->assertUnauthorized();
        $this->putJson('/api/reservations/'.$reservation->id, $this->data())->assertUnauthorized();
        $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')->assertUnauthorized();
    }

    public function test_invalid_dates_and_time_ranges_are_rejected(): void
    {
        $this->postJson('/api/reservations', $this->data(['date' => '2026-02-30']))
            ->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->postJson('/api/reservations', $this->data(['heure_debut' => '10:00', 'heure_fin' => '09:00']))
            ->assertUnprocessable()->assertJsonValidationErrors('heure_fin');
        $this->postJson('/api/reservations', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['salle_id', 'cours_id', 'enseignant_id', 'date', 'heure_debut', 'heure_fin']);
    }

    public function test_create_and_update_must_fit_inside_inclusive_booking_hours(): void
    {
        $slot = $this->data(['heure_debut' => '08:15', 'heure_fin' => '18:15']);
        $id = $this->postJson('/api/reservations', $slot)->assertCreated()->json('reservation.id');
        $slot['date'] = '2027-03-13';
        foreach (['heure_debut' => '08:14', 'heure_fin' => '18:16'] as $field => $time) {
            $outside = array_merge($slot, [$field => $time]);
            $this->postJson('/api/reservations', $outside)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->putJson('/api/reservations/'.$id, $outside)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseHas('reservations', ['id' => $id, 'date' => '2027-03-12']);
        $this->putJson('/api/reservations/'.$id, $slot)->assertOk();
    }

    public function test_nonexistent_casablanca_clock_change_time_is_rejected(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-01 00:00:00', 'UTC'));
        $this->postJson('/api/reservations', $this->data([
            'date' => '2026-03-22', 'heure_debut' => '02:30', 'heure_fin' => '03:30',
        ]))->assertUnprocessable()->assertJsonValidationErrors('heure_debut');
    }
}
