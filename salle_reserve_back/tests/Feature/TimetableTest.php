<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimetableTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;
    private Salle $room;
    private Salle $otherRoom;
    private Cours $course;
    private Enseignant $teacher;
    private Enseignant $otherTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creator = User::factory()->create(['role' => 'admin']);
        $this->room = Salle::create(['nom' => 'A1', 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
        $this->otherRoom = Salle::create(['nom' => 'B1', 'capacite' => 30, 'localisation' => 'B', 'statut' => 'disponible']);
        $this->course = Cours::create(['nom' => 'Math', 'description' => 'Description']);
        $account = User::factory()->create(['role' => 'enseignant']);
        $this->teacher = Enseignant::create(['nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com', 'user_id' => $account->id]);
        $this->otherTeacher = Enseignant::create(['nom' => 'Smith', 'prenom' => 'Alex', 'email' => 'alex@example.com']);
    }

    private function reservation(array $overrides = []): Reservation
    {
        return Reservation::create(array_merge([
            'salle_id' => $this->room->id, 'cours_id' => $this->course->id,
            'enseignant_id' => $this->teacher->id, 'user_id' => $this->creator->id,
            'date' => '2026-11-21', 'heure_debut' => '09:00', 'heure_fin' => '10:00', 'statut' => 'confirmee',
        ], $overrides));
    }

    private function loginAsRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);
        return $user;
    }

    /** @dataProvider roles */
    public function test_all_roles_see_confirmed_events_without_private_account_fields(string $role): void
    {
        $this->loginAsRole($role);
        $reservation = $this->reservation();
        $this->reservation(['statut' => 'annulee', 'date' => '2026-11-22']);

        $this->getJson('/api/timetable?start_date=2026-11-21&end_date=2026-11-22')
            ->assertOk()->assertJsonCount(1, 'reservations')
            ->assertJsonPath('timezone', 'Africa/Casablanca')
            ->assertJsonPath('reservations.0.id', $reservation->id)
            ->assertJsonPath('reservations.0.start', '2026-11-21T09:00:00')
            ->assertJsonPath('reservations.0.end', '2026-11-21T10:00:00')
            ->assertJsonPath('reservations.0.salle.nom', 'A1')
            ->assertJsonPath('reservations.0.cours.nom', 'Math')
            ->assertJsonPath('reservations.0.enseignant.nom', 'Doe')
            ->assertJsonPath('reservations.0.enseignant.prenom', 'Jane')
            ->assertJsonMissingPath('reservations.0.enseignant.email')
            ->assertJsonMissingPath('reservations.0.enseignant.user_id')
            ->assertJsonMissingPath('reservations.0.user_id')
            ->assertJsonMissingPath('reservations.0.user');

        $this->getJson('/api/reservations')->assertOk()->assertJsonCount(2, 'reservations');
    }

    public static function roles(): array
    {
        return [['admin'], ['responsable'], ['enseignant']];
    }

    public function test_guest_cannot_view_timetable(): void
    {
        $this->getJson('/api/timetable?start_date=2026-11-21&end_date=2026-11-22')->assertUnauthorized();
    }

    public function test_teacher_can_view_another_teachers_timetable_without_edit_rights(): void
    {
        $viewer = $this->loginAsRole('enseignant');
        $this->otherTeacher->update(['user_id' => $viewer->id]);
        $reservation = $this->reservation();
        $this->getJson('/api/timetable?start_date=2026-11-21&end_date=2026-11-21&enseignant_id='.$this->teacher->id)
            ->assertOk()->assertJsonPath('reservations.0.id', $reservation->id);
        $this->patchJson('/api/reservations/'.$reservation->id.'/cancel')->assertForbidden();
    }

    public function test_range_is_inclusive_and_results_are_sorted(): void
    {
        $this->loginAsRole('admin');
        $first = $this->reservation(['date' => '2026-11-01', 'heure_debut' => '08:00']);
        $late = $this->reservation(['date' => '2026-11-30', 'heure_debut' => '11:00', 'heure_fin' => '12:00']);
        $early = $this->reservation(['date' => '2026-11-30', 'heure_debut' => '08:00']);
        $this->reservation(['date' => '2026-10-31']);
        $this->reservation(['date' => '2026-12-01']);

        $this->getJson('/api/timetable?start_date=2026-11-01&end_date=2026-11-30')
            ->assertOk()->assertJsonCount(3, 'reservations')
            ->assertJsonPath('reservations.0.id', $first->id)
            ->assertJsonPath('reservations.1.id', $early->id)
            ->assertJsonPath('reservations.2.id', $late->id);
    }

    public function test_filters_support_room_teacher_and_combination(): void
    {
        $this->loginAsRole('responsable');
        $first = $this->reservation();
        $second = $this->reservation(['salle_id' => $this->otherRoom->id]);
        $third = $this->reservation(['enseignant_id' => $this->otherTeacher->id]);
        $base = '/api/timetable?start_date=2026-11-21&end_date=2026-11-21';

        $this->getJson($base.'&salle_id='.$this->room->id)->assertOk()->assertJsonCount(2, 'reservations');
        $this->getJson($base.'&enseignant_id='.$this->teacher->id)->assertOk()->assertJsonCount(2, 'reservations');
        $this->getJson($base.'&salle_id='.$this->room->id.'&enseignant_id='.$this->teacher->id)
            ->assertOk()->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $first->id);
        $this->getJson($base.'&salle_id='.$this->otherRoom->id.'&enseignant_id='.$this->otherTeacher->id)
            ->assertOk()->assertJsonCount(0, 'reservations');
    }

    /** @dataProvider invalidQueries */
    public function test_invalid_queries_are_rejected(string $query, string $field): void
    {
        $this->loginAsRole('admin');
        $this->getJson('/api/timetable?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidQueries(): array
    {
        return [
            'missing dates' => ['', 'start_date'],
            'invalid date' => ['start_date=2026-02-30&end_date=2026-03-01', 'start_date'],
            'reversed range' => ['start_date=2026-11-22&end_date=2026-11-21', 'end_date'],
            'range too large' => ['start_date=2026-01-01&end_date=2026-03-04', 'end_date'],
            'invalid room' => ['start_date=2026-11-01&end_date=2026-11-30&salle_id=99999', 'salle_id'],
            'invalid teacher' => ['start_date=2026-11-01&end_date=2026-11-30&enseignant_id=abc', 'enseignant_id'],
        ];
    }

    public function test_62_day_inclusive_range_is_allowed_including_clock_change(): void
    {
        $this->loginAsRole('admin');
        $this->getJson('/api/timetable?start_date=2026-02-01&end_date=2026-04-03')->assertOk();
        $this->getJson('/api/timetable?start_date=2026-02-01&end_date=2026-04-04')
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');
    }

    public function test_timetable_is_not_paginated_with_the_list_endpoints(): void
    {
        $this->loginAsRole('admin');
        for ($i = 0; $i < 12; $i++) {
            $this->reservation();
        }
        $this->getJson('/api/timetable?start_date=2026-11-21&end_date=2026-11-21')
            ->assertOk()->assertJsonCount(12, 'reservations')->assertJsonMissingPath('pagination');
    }
}
