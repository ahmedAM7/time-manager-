<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoursManagementTest extends TestCase
{
    use RefreshDatabase;

    private function loginAsRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);

        return $user;
    }

    /** @dataProvider roles */
    public function test_all_roles_can_view_courses(string $role): void
    {
        $this->loginAsRole($role);
        Cours::create(['nom' => 'Mathématiques', 'description' => 'Algèbre']);

        $this->getJson('/api/cours')->assertOk()
            ->assertJsonPath('cours.0.nom', 'Mathématiques')
            ->assertJsonPath('cours.0.description', 'Algèbre');
    }

    public static function roles(): array
    {
        return [['admin'], ['responsable'], ['enseignant']];
    }

    public static function nonAdminRoles(): array
    {
        return [['responsable'], ['enseignant']];
    }

    public function test_unauthenticated_users_cannot_access_course_routes(): void
    {
        $cours = Cours::create(['nom' => 'Math']);
        $this->getJson('/api/cours')->assertUnauthorized();
        $this->postJson('/api/cours', [])->assertUnauthorized();
        $this->putJson('/api/cours/'.$cours->id, [])->assertUnauthorized();
        $this->deleteJson('/api/cours/'.$cours->id)->assertUnauthorized();
    }

    /** @dataProvider nonAdminRoles */
    public function test_responsable_or_unlinked_teacher_cannot_write_courses(string $role): void
    {
        $this->loginAsRole($role);
        $cours = Cours::create(['nom' => 'Math']);
        $this->postJson('/api/cours', ['nom' => 'Physique'])->assertForbidden();
        $this->putJson('/api/cours/'.$cours->id, ['nom' => 'Physique'])->assertForbidden();
        $this->deleteJson('/api/cours/'.$cours->id)->assertForbidden();
        $this->assertDatabaseHas('cours', ['id' => $cours->id, 'nom' => 'Math']);
        $this->assertDatabaseCount('cours', 1);
    }

    public function test_admin_can_create_update_and_delete_course_without_history(): void
    {
        $this->loginAsRole('admin');
        $response = $this->postJson('/api/cours', [
            'nom' => 'Math', 'description' => 'Algèbre',
        ])->assertCreated()->assertJsonPath('cours.nom', 'Math');
        $id = $response->json('cours.id');

        $this->putJson('/api/cours/'.$id, ['nom' => 'Mathématiques', 'description' => null])
            ->assertOk()->assertJsonPath('cours.nom', 'Mathématiques')
            ->assertJsonPath('cours.description', null);
        $this->deleteJson('/api/cours/'.$id)->assertOk();
        $this->assertDatabaseMissing('cours', ['id' => $id]);
    }

    public function test_teacher_can_add_a_course_only_for_their_active_profile(): void
    {
        $account = $this->loginAsRole('enseignant');
        $teacher = Enseignant::create(['user_id' => $account->id, 'nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.test']);
        $other = Enseignant::create(['nom' => 'Benali', 'prenom' => 'Sara', 'email' => 'sara@example.test']);
        $this->postJson('/api/cours', ['nom' => 'Analyse', 'enseignant_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('enseignant_id');
        $this->assertDatabaseCount('cours', 0);
        $id = $this->postJson('/api/cours', ['nom' => 'Analyse'])->assertCreated()->json('cours.id');
        $this->assertDatabaseHas('cours', ['id' => $id, 'enseignant_id' => $teacher->id]);
        $this->getJson('/api/cours?search=Analyse')->assertOk()->assertJsonPath('cours.0.id', $id)->assertJsonPath('cours.0.can_manage', true);
        $this->putJson('/api/cours/'.$id, ['nom' => 'Autre', 'enseignant_id' => $other->id])->assertUnprocessable();
        $this->putJson('/api/cours/'.$id, ['nom' => 'Analyse II'])->assertOk()->assertJsonPath('cours.nom', 'Analyse II');
        $secondId = $this->postJson('/api/cours', ['nom' => 'Algèbre'])->assertCreated()->json('cours.id');
        $this->deleteJson('/api/cours/'.$secondId)->assertOk();
        $this->assertDatabaseMissing('cours', ['id' => $secondId]);
        $foreignCourse = new Cours(['nom' => 'Physique']);
        $foreignCourse->enseignant_id = $other->id;
        $foreignCourse->save();
        $this->getJson('/api/cours?search=Physique')->assertOk()->assertJsonPath('cours.0.can_manage', false);
        $this->putJson('/api/cours/'.$foreignCourse->id, ['nom' => 'Autre'])->assertForbidden();
        $this->deleteJson('/api/cours/'.$foreignCourse->id)->assertForbidden();
        $teacher->update(['actif' => false]);
        $this->putJson('/api/cours/'.$id, ['nom' => 'Autre'])->assertForbidden();
        $this->deleteJson('/api/cours/'.$id)->assertForbidden();
        $this->postJson('/api/cours', ['nom' => 'Autre'])->assertForbidden();
        $teacher->delete();
        $this->assertDatabaseHas('cours', ['id' => $id, 'enseignant_id' => null]);
    }

    public function test_missing_course_returns_not_found(): void
    {
        $this->loginAsRole('admin');
        $this->putJson('/api/cours/99999', ['nom' => 'Math'])->assertNotFound();
        $this->deleteJson('/api/cours/99999')->assertNotFound();
    }

    /** @dataProvider statuses */
    public function test_course_with_reservation_history_cannot_be_deleted(string $status): void
    {
        $admin = $this->loginAsRole('admin');
        $cours = Cours::create(['nom' => 'Math']);
        $salle = Salle::create(['nom' => 'A1', 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
        $teacher = Enseignant::create(['nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com']);
        $reservation = Reservation::create([
            'cours_id' => $cours->id, 'salle_id' => $salle->id, 'enseignant_id' => $teacher->id,
            'user_id' => $admin->id, 'date' => '2027-02-10', 'heure_debut' => '09:00',
            'heure_fin' => '10:00', 'statut' => $status,
        ]);

        $this->deleteJson('/api/cours/'.$cours->id)->assertStatus(409)
            ->assertJsonPath('message', 'Ce cours ne peut pas être supprimé car il possède un historique de réservations.');
        $this->assertDatabaseHas('cours', ['id' => $cours->id]);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'statut' => $status]);
    }

    public static function statuses(): array
    {
        return [['confirmee'], ['annulee']];
    }

    /** @dataProvider invalidCourseData */
    public function test_invalid_course_data_is_rejected(array $data, string $field): void
    {
        $this->loginAsRole('admin');
        $this->postJson('/api/cours', $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('cours', 0);
    }

    public static function invalidCourseData(): array
    {
        return [
            'missing name' => [[], 'nom'],
            'empty name' => [['nom' => ''], 'nom'],
            'long name' => [['nom' => str_repeat('A', 151)], 'nom'],
            'non-string name' => [['nom' => ['Math']], 'nom'],
            'non-string description' => [['nom' => 'Math', 'description' => ['not text']], 'description'],
        ];
    }

    public function test_update_rejects_invalid_fields_without_changing_course(): void
    {
        $this->loginAsRole('admin');
        $cours = Cours::create(['nom' => 'Math', 'description' => 'Original']);
        $this->putJson('/api/cours/'.$cours->id, ['nom' => '', 'description' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors(['nom', 'description']);
        $this->assertDatabaseHas('cours', ['id' => $cours->id, 'nom' => 'Math', 'description' => 'Original']);
    }
}
