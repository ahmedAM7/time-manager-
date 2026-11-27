<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnseignantManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-21 09:30:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function loginAsRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);
        return $user;
    }

    private function teacher(array $attributes = []): Enseignant
    {
        return Enseignant::create(array_merge([
            'nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com',
        ], $attributes))->fresh();
    }

    private function reservation(Enseignant $teacher, User $creator, string $status = 'confirmee'): Reservation
    {
        $salle = Salle::create(['nom' => 'A1', 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
        $cours = Cours::create(['nom' => 'Math']);
        return Reservation::create([
            'salle_id' => $salle->id, 'cours_id' => $cours->id, 'enseignant_id' => $teacher->id,
            'user_id' => $creator->id, 'date' => '2027-02-10', 'heure_debut' => '09:00',
            'heure_fin' => '10:00', 'statut' => $status,
        ]);
    }

    /** @dataProvider roles */
    public function test_all_roles_can_list_teachers_with_limited_teacher_view(string $role): void
    {
        $this->loginAsRole($role);
        $account = User::factory()->create(['role' => 'enseignant']);
        $teacher = $this->teacher(['user_id' => $account->id]);
        $response = $this->getJson('/api/enseignants')->assertOk()
            ->assertJsonPath('enseignants.0.nom', 'Doe')
            ->assertJsonPath('enseignants.0.id', $teacher->id)
            ->assertJsonPath('enseignants.0.actif', true);
        if ($role === 'enseignant') {
            $response->assertJsonMissingPath('enseignants.0.email')->assertJsonMissingPath('enseignants.0.user_id');
        } else {
            $response->assertJsonPath('enseignants.0.email', 'jane@example.com')
                ->assertJsonPath('enseignants.0.user_id', $account->id);
        }
    }

    public static function roles(): array { return [['admin'], ['responsable'], ['enseignant']]; }
    public static function nonAdminRoles(): array { return [['responsable'], ['enseignant']]; }

    public function test_guest_cannot_access_teacher_routes(): void
    {
        $teacher = $this->teacher();
        $this->getJson('/api/enseignants')->assertUnauthorized();
        $this->postJson('/api/enseignants', [])->assertUnauthorized();
        $this->putJson('/api/enseignants/'.$teacher->id, [])->assertUnauthorized();
        $this->deleteJson('/api/enseignants/'.$teacher->id)->assertUnauthorized();
    }

    /** @dataProvider nonAdminRoles */
    public function test_non_admin_cannot_create_update_or_delete(string $role): void
    {
        $this->loginAsRole($role);
        $teacher = $this->teacher();
        $this->postJson('/api/enseignants', [])->assertForbidden();
        $this->putJson('/api/enseignants/'.$teacher->id, ['actif' => false])->assertForbidden();
        $this->deleteJson('/api/enseignants/'.$teacher->id)->assertForbidden();
        $this->assertDatabaseHas('enseignants', ['id' => $teacher->id, 'actif' => true]);
    }

    public function test_admin_can_create_update_and_delete_without_deleting_login_account(): void
    {
        $this->loginAsRole('admin');
        $account = User::factory()->create(['role' => 'enseignant']);
        $response = $this->postJson('/api/enseignants', [
            'nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com', 'user_id' => $account->id,
        ])->assertCreated()->assertJsonPath('enseignant.actif', true);
        $id = $response->json('enseignant.id');
        $this->putJson('/api/enseignants/'.$id, ['prenom' => 'Janet', 'actif' => false])
            ->assertOk()->assertJsonPath('enseignant.prenom', 'Janet')->assertJsonPath('enseignant.actif', false);
        $this->assertDatabaseHas('users', ['id' => $account->id, 'role' => 'enseignant']);
        $this->deleteJson('/api/enseignants/'.$id)->assertOk();
        $this->assertDatabaseMissing('enseignants', ['id' => $id]);
        $this->assertDatabaseHas('users', ['id' => $account->id, 'role' => 'enseignant']);
    }

    public function test_deactivation_revokes_tokens_and_blocks_login_until_reactivated(): void
    {
        $this->loginAsRole('admin');
        $account = User::factory()->create(['role' => 'enseignant', 'password' => \Illuminate\Support\Facades\Hash::make('password123')]);
        $accountToken = $account->createToken('account')->plainTextToken;
        $teacher = $this->teacher(['user_id' => $account->id]);
        $this->putJson('/api/enseignants/'.$teacher->id, ['actif' => false])->assertOk();
        $this->assertDatabaseHas('users', ['id' => $account->id, 'login_enabled' => false]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $account->id]);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withToken($accountToken)->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/login', ['username' => $account->username, 'password' => 'password123'])->assertUnprocessable();
        $this->postJson('/api/session/login', ['username' => $account->username, 'password' => 'password123'], ['Origin' => 'http://localhost:3000'])->assertUnprocessable();

        \Illuminate\Support\Facades\Auth::forgetGuards();
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->withToken($admin->createToken('another')->plainTextToken)
            ->putJson('/api/enseignants/'.$teacher->id, ['actif' => true])->assertOk();
        $this->assertDatabaseHas('users', ['id' => $account->id, 'login_enabled' => true]);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withToken($accountToken)->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/login', ['username' => $account->username, 'password' => 'password123'])->assertOk();
    }

    public function test_reactivation_does_not_restore_a_previously_logged_in_session(): void
    {
        $account = User::factory()->create(['role' => 'enseignant', 'password' => \Illuminate\Support\Facades\Hash::make('password123')]);
        $teacher = $this->teacher(['user_id' => $account->id]);
        $origin = ['Origin' => 'http://localhost:3000'];
        $this->postJson('/api/session/login', ['username' => $account->username, 'password' => 'password123'], $origin)->assertOk();
        $oldSession = $this->app['session.store']->all();

        $this->flushSession();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $admin->createToken('admin')->plainTextToken;
        $this->withToken($adminToken)->putJson('/api/enseignants/'.$teacher->id, ['actif' => false])->assertOk();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withToken($adminToken)->putJson('/api/enseignants/'.$teacher->id, ['actif' => true])->assertOk();

        $this->flushSession();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withSession($oldSession)->withHeaders(['Authorization' => ''])->getJson('/api/user', $origin)->assertUnauthorized();
    }

    public function test_deactivation_blocks_an_existing_browser_session_on_the_next_request(): void
    {
        $account = User::factory()->create(['role' => 'enseignant', 'password' => \Illuminate\Support\Facades\Hash::make('password123')]);
        $teacher = $this->teacher(['user_id' => $account->id]);
        $origin = ['Origin' => 'http://localhost:3000'];
        $this->postJson('/api/session/login', ['username' => $account->username, 'password' => 'password123'], $origin)->assertOk();
        $oldSession = $this->app['session.store']->all();
        $this->flushSession();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('admin')->plainTextToken)
            ->putJson('/api/enseignants/'.$teacher->id, ['actif' => false])->assertOk();
        $this->flushSession();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withSession($oldSession)->withHeaders(['Authorization' => ''])->getJson('/api/user', $origin)->assertUnauthorized();
    }

    public function test_creating_an_inactive_teacher_disables_a_linked_account(): void
    {
        $this->loginAsRole('admin');
        $account = User::factory()->create(['role' => 'enseignant']);
        $account->createToken('before')->plainTextToken;
        $this->postJson('/api/enseignants', [
            'nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.com',
            'user_id' => $account->id, 'actif' => false,
        ])->assertCreated();
        $this->assertDatabaseHas('users', ['id' => $account->id, 'login_enabled' => false]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $account->id]);
    }

    public function test_deleting_an_active_teacher_disables_but_preserves_the_linked_account(): void
    {
        $this->loginAsRole('admin');
        $account = User::factory()->create(['role' => 'enseignant']);
        $account->createToken('before');
        $teacher = $this->teacher(['user_id' => $account->id]);
        $this->deleteJson('/api/enseignants/'.$teacher->id)->assertOk();
        $this->assertDatabaseMissing('enseignants', ['id' => $teacher->id]);
        $this->assertDatabaseHas('users', ['id' => $account->id, 'login_enabled' => false]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $account->id]);
    }

    /** @dataProvider statuses */
    public function test_reservation_history_prevents_deletion_and_account_reassignment(string $status): void
    {
        $admin = $this->loginAsRole('admin');
        $account = User::factory()->create(['role' => 'enseignant']);
        $newAccount = User::factory()->create(['role' => 'enseignant']);
        $teacher = $this->teacher(['user_id' => $account->id]);
        $reservation = $this->reservation($teacher, $admin, $status);
        $this->deleteJson('/api/enseignants/'.$teacher->id)->assertStatus(409);
        $this->putJson('/api/enseignants/'.$teacher->id, ['user_id' => null])->assertStatus(409);
        $this->putJson('/api/enseignants/'.$teacher->id, ['user_id' => $newAccount->id])->assertStatus(409);
        $this->putJson('/api/enseignants/'.$teacher->id, ['actif' => false])->assertOk();
        $this->assertDatabaseHas('enseignants', ['id' => $teacher->id, 'user_id' => $account->id, 'actif' => false]);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id]);
        $this->assertDatabaseHas('users', ['id' => $account->id]);
    }

    public static function statuses(): array { return [['confirmee'], ['annulee']]; }

    public function test_validation_requires_valid_unique_email_and_eligible_unlinked_account(): void
    {
        $this->loginAsRole('admin');
        $account = User::factory()->create(['role' => 'enseignant']);
        $adminAccount = User::factory()->create(['role' => 'admin']);
        $existing = $this->teacher(['user_id' => $account->id]);
        $this->postJson('/api/enseignants', [])->assertUnprocessable()->assertJsonValidationErrors(['nom', 'prenom', 'email']);
        $this->postJson('/api/enseignants', ['nom' => 'X', 'prenom' => 'Y', 'email' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/enseignants', ['nom' => 'X', 'prenom' => 'Y', 'email' => $existing->email, 'user_id' => $account->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'user_id']);
        $this->postJson('/api/enseignants', ['nom' => 'X', 'prenom' => 'Y', 'email' => 'new@example.com', 'user_id' => $adminAccount->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->putJson('/api/enseignants/'.$existing->id, ['email' => $existing->email, 'user_id' => $account->id])->assertOk();
    }

    public function test_inactive_teacher_cannot_receive_a_new_or_reassigned_reservation(): void
    {
        $manager = $this->loginAsRole('responsable');
        $teacher = $this->teacher();
        $inactive = $this->teacher(['nom' => 'Inactive', 'email' => 'inactive@example.com', 'actif' => false]);
        $reservation = $this->reservation($teacher, $manager);
        $data = [
            'salle_id' => $reservation->salle_id, 'cours_id' => $reservation->cours_id,
            'enseignant_id' => $inactive->id, 'date' => '2027-02-11',
            'heure_debut' => '09:00', 'heure_fin' => '10:00',
        ];
        $this->postJson('/api/reservations', $data)->assertUnprocessable()->assertJsonValidationErrors('enseignant_id');
        $this->putJson('/api/reservations/'.$reservation->id, $data)->assertUnprocessable()->assertJsonValidationErrors('enseignant_id');
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'enseignant_id' => $teacher->id]);
    }

    public function test_existing_reservation_can_be_updated_after_teacher_deactivation(): void
    {
        $manager = $this->loginAsRole('responsable');
        $teacher = $this->teacher(['actif' => false]);
        $reservation = $this->reservation($teacher, $manager);
        $this->putJson('/api/reservations/'.$reservation->id, [
            'salle_id' => $reservation->salle_id, 'cours_id' => $reservation->cours_id,
            'enseignant_id' => $teacher->id, 'date' => '2027-02-11',
            'heure_debut' => '09:00', 'heure_fin' => '10:00',
        ])->assertOk();
    }

    public function test_teacher_reservation_responses_do_not_expose_teacher_emails_or_account_links(): void
    {
        $account = $this->loginAsRole('enseignant');
        $teacher = $this->teacher(['user_id' => $account->id]);
        $reservation = $this->reservation($teacher, $account);
        $this->getJson('/api/reservations')->assertOk()
            ->assertJsonMissingPath('reservations.0.enseignant.email')
            ->assertJsonMissingPath('reservations.0.enseignant.user_id');
        $this->putJson('/api/reservations/'.$reservation->id, [
            'salle_id' => $reservation->salle_id, 'cours_id' => $reservation->cours_id,
            'enseignant_id' => $teacher->id, 'date' => '2027-02-11',
            'heure_debut' => '09:00', 'heure_fin' => '10:00',
        ])->assertOk()->assertJsonMissingPath('reservation.enseignant.email')
            ->assertJsonMissingPath('reservation.enseignant.user_id');
    }
}
