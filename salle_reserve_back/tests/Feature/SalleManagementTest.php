<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalleManagementTest extends TestCase
{
    use RefreshDatabase;

    private function salle(array $overrides = []): Salle
    {
        return Salle::create(array_merge([
            'nom' => 'Salle A',
            'capacite' => 30,
            'localisation' => 'Bâtiment 1',
            'statut' => 'disponible',
        ], $overrides));
    }

    private function authenticatedAs(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);

        return $user;
    }

    public function test_admin_can_delete_an_unreserved_classroom(): void
    {
        $this->authenticatedAs('admin');
        $salle = $this->salle();

        $this->deleteJson('/api/salles/'.$salle->id)->assertOk()
            ->assertJsonPath('message', 'Salle supprimée avec succès.');
        $this->assertDatabaseMissing('salles', ['id' => $salle->id]);
    }

    /** @dataProvider nonAdminRoles */
    public function test_non_admin_cannot_delete_a_classroom(string $role): void
    {
        $this->authenticatedAs($role);
        $salle = $this->salle();

        $this->deleteJson('/api/salles/'.$salle->id)->assertForbidden();
        $this->assertDatabaseHas('salles', ['id' => $salle->id]);
    }

    public static function nonAdminRoles(): array
    {
        return [['responsable'], ['enseignant']];
    }

    public function test_a_guest_cannot_delete_a_classroom(): void
    {
        $salle = $this->salle();
        $this->deleteJson('/api/salles/'.$salle->id)->assertUnauthorized();
        $this->assertDatabaseHas('salles', ['id' => $salle->id]);
    }

    public function test_deleting_a_missing_classroom_returns_not_found(): void
    {
        $this->authenticatedAs('admin');
        $this->deleteJson('/api/salles/99999')->assertNotFound();
    }

    /** @dataProvider reservationStatuses */
    public function test_classroom_with_reservation_history_cannot_be_deleted(string $status): void
    {
        $admin = $this->authenticatedAs('admin');
        $salle = $this->salle();
        $cours = Cours::create(['nom' => 'Mathématiques']);
        $enseignant = Enseignant::create([
            'nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com',
        ]);
        $reservation = Reservation::create([
            'salle_id' => $salle->id, 'cours_id' => $cours->id,
            'enseignant_id' => $enseignant->id, 'user_id' => $admin->id,
            'date' => '2027-01-05', 'heure_debut' => '09:00', 'heure_fin' => '10:00',
            'statut' => $status,
        ]);

        $this->deleteJson('/api/salles/'.$salle->id)->assertStatus(409)
            ->assertJsonPath('message', 'Cette salle ne peut pas être supprimée car elle possède un historique de réservations.');
        $this->assertDatabaseHas('salles', ['id' => $salle->id]);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'statut' => $status]);
    }

    public static function reservationStatuses(): array
    {
        return [['confirmee'], ['annulee']];
    }

    public function test_admin_cannot_create_a_duplicate_classroom_name(): void
    {
        $this->authenticatedAs('admin');
        $salle = $this->salle();

        $this->postJson('/api/salles', [
            'nom' => $salle->nom, 'capacite' => 20,
            'localisation' => 'Bâtiment 2', 'statut' => 'disponible',
        ])->assertUnprocessable()->assertJsonValidationErrors('nom');
        $this->assertDatabaseCount('salles', 1);
    }

    public function test_update_rejects_another_classrooms_name_but_accepts_its_own(): void
    {
        $this->authenticatedAs('admin');
        $first = $this->salle();
        $second = $this->salle(['nom' => 'Salle B']);

        $this->putJson('/api/salles/'.$second->id, ['nom' => $first->nom])
            ->assertUnprocessable()->assertJsonValidationErrors('nom');
        $this->assertDatabaseHas('salles', ['id' => $second->id, 'nom' => 'Salle B']);
        $this->putJson('/api/salles/'.$second->id, ['nom' => 'Salle B'])
            ->assertOk()->assertJsonPath('salle.nom', 'Salle B');
    }

    /** @dataProvider invalidClassroomData */
    public function test_invalid_classroom_data_is_rejected(array $overrides, string $field): void
    {
        $this->authenticatedAs('admin');
        $data = array_merge([
            'nom' => 'Salle A', 'capacite' => 30,
            'localisation' => 'Bâtiment 1', 'statut' => 'disponible',
        ], $overrides);

        $this->postJson('/api/salles', $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('salles', 0);
    }

    public static function invalidClassroomData(): array
    {
        return [
            'missing name' => [['nom' => ''], 'nom'],
            'name longer than the database column' => [['nom' => str_repeat('A', 101)], 'nom'],
            'zero capacity' => [['capacite' => 0], 'capacite'],
            'non-integer capacity' => [['capacite' => 'many'], 'capacite'],
            'missing location' => [['localisation' => ''], 'localisation'],
            'unknown status' => [['statut' => 'inconnu'], 'statut'],
        ];
    }

    public function test_responsable_cannot_update_a_classroom(): void
    {
        $this->authenticatedAs('responsable');
        $salle = $this->salle();

        $this->putJson('/api/salles/'.$salle->id, ['capacite' => 50])->assertForbidden();
        $this->assertDatabaseHas('salles', ['id' => $salle->id, 'capacite' => 30]);
    }
}
