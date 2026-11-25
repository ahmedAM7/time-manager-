<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyReservationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_sees_only_assigned_reservations_including_those_created_by_others(): void
    {
        $planner = User::factory()->create(['role' => 'responsable']);
        $account = User::factory()->create(['role' => 'enseignant']);
        $otherAccount = User::factory()->create(['role' => 'enseignant']);
        $teacher = Enseignant::create(['user_id' => $account->id, 'nom' => 'Ali', 'prenom' => 'Sara', 'email' => 'sara@example.test']);
        $other = Enseignant::create(['user_id' => $otherAccount->id, 'nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.test']);
        $room = Salle::create(['nom' => 'A1', 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
        $course = Cours::create(['nom' => 'Math']);
        $base = ['salle_id' => $room->id, 'cours_id' => $course->id, 'user_id' => $planner->id, 'date' => '2027-05-01', 'heure_debut' => '09:00', 'heure_fin' => '10:00', 'statut' => 'confirmee'];
        $own = Reservation::create($base + ['enseignant_id' => $teacher->id]);
        $otherBooking = Reservation::create($base + ['enseignant_id' => $other->id]);
        Reservation::create(array_merge($base, ['enseignant_id' => $teacher->id, 'statut' => 'annulee']));
        $this->withToken($account->createToken('test')->plainTextToken);
        $this->getJson('/api/mon-profil-enseignant')->assertOk()->assertJsonPath('enseignant.id', $teacher->id)
            ->assertJsonMissingPath('enseignant.email')->assertJsonMissingPath('enseignant.user_id');
        $this->getJson('/api/mes-reservations?start_date=2027-05-01&end_date=2027-05-01&statut=confirmee')
            ->assertOk()->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $own->id)
            ->assertJsonPath('pagination.total', 1)->assertJsonMissingPath('reservations.0.user')
            ->assertJsonMissingPath('reservations.0.user_id')->assertJsonMissingPath('reservations.0.enseignant.email')
            ->assertJsonMissingPath('reservations.0.enseignant.user_id');
        $this->getJson('/api/mes-reservations?enseignant_id='.$other->id)->assertOk()->assertJsonCount(0, 'reservations');
        $this->getJson('/api/reservations?statut=confirmee')->assertOk()->assertJsonCount(2, 'reservations')
            ->assertJsonMissingPath('reservations.0.user')->assertJsonMissingPath('reservations.0.user_id')
            ->assertJsonMissingPath('reservations.1.enseignant.email')->assertJsonMissingPath('reservations.1.enseignant.user_id');
        $this->getJson('/api/timetable?start_date=2027-05-01&end_date=2027-05-01')->assertOk()
            ->assertJsonCount(2, 'reservations')->assertJsonMissingPath('reservations.0.user');
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withToken($otherAccount->createToken('test')->plainTextToken)->getJson('/api/mes-reservations?statut=confirmee')
            ->assertOk()->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $otherBooking->id);
    }

    public function test_unlinked_teacher_sees_an_empty_list_and_other_roles_cannot_use_it(): void
    {
        $teacher = User::factory()->create(['role' => 'enseignant']);
        $this->withToken($teacher->createToken('test')->plainTextToken)->getJson('/api/mes-reservations')->assertOk()->assertJsonCount(0, 'reservations');
        $this->getJson('/api/mon-profil-enseignant')->assertOk()->assertJsonPath('enseignant', null);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('test')->plainTextToken)->getJson('/api/mes-reservations')->assertForbidden();
        $this->getJson('/api/mon-profil-enseignant')->assertForbidden();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/mes-reservations')->assertUnauthorized();
    }
}
