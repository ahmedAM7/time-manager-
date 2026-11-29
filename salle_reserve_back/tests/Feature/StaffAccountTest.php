<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffAccountTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);
        return $user;
    }

    public static function restrictedActors(): array { return [['enseignant'], ['responsable'], [null]]; }

    /** @dataProvider restrictedActors */
    public function test_both_directories_and_all_writes_are_admin_only(?string $role): void
    {
        if ($role) $this->signIn($role);
        foreach (['admin', 'responsable'] as $type) {
            $target = User::factory()->create(['role' => $type]);
            $url = '/api/comptes/'.$type;
            foreach ([['GET', $url], ['POST', $url], ['PUT', "$url/$target->id"], ['DELETE', "$url/$target->id"]] as [$method, $path]) {
                $this->json($method, $path)->assertStatus($role ? 403 : 401);
            }
        }
    }

    public static function managedRoles(): array { return [['admin'], ['responsable']]; }

    /** @dataProvider managedRoles */
    public function test_provisioned_accounts_require_password_change(string $role): void
    {
        $this->signIn('admin');
        $data = ['username' => 'nouveau', 'password' => 'temporaire123', 'password_confirmation' => 'temporaire123'];
        $url = '/api/comptes/'.$role;
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors(['nom', 'prenom']);
        $data += ['nom' => 'Benali', 'prenom' => 'Sara'];
        $this->postJson($url, array_merge($data, ['password_confirmation' => 'different']))->assertUnprocessable();
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('compte.role', $role)->assertJsonMissingPath('compte.password');
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('username');
        $user = User::where('username', 'nouveau')->firstOrFail();
        $table = $role === 'admin' ? 'administrateurs' : 'responsables_planning';
        $this->assertDatabaseHas($table, ['user_id' => $user->id, 'nom' => 'Benali', 'prenom' => 'Sara']);
        $this->putJson($url.'/'.$user->id, ['nom' => 'Amrani', 'prenom' => 'Sara'])->assertOk()->assertJsonPath('compte.nom', 'Amrani');
        $this->assertTrue(Hash::check($data['password'], $user->password));
        Auth::forgetGuards();
        $this->withToken($user->createToken('new')->plainTextToken)->getJson('/api/dashboard/'.$role)
            ->assertForbidden()->assertJsonPath('password_change_required', true);
    }

    public function test_search_is_literal_role_scoped_paginated_and_returns_only_directory_fields(): void
    {
        $this->signIn('admin');
        foreach (['alpha_1', 'beta_2', 'alphaX1'] as $name) User::factory()->create(['role' => 'responsable', 'username' => $name]);
        User::factory()->create(['role' => 'enseignant', 'username' => 'teacher_1']);
        $res = $this->getJson('/api/comptes/responsable?search=_&page=2&per_page=1')->assertOk()
            ->assertJsonPath('pagination.total', 2)->assertJsonCount(1, 'comptes')->assertJsonPath('comptes.0.username', 'beta_2');
        $this->assertEqualsCanonicalizing(['id', 'username', 'role', 'login_enabled', 'nom', 'prenom'], array_keys($res->json('comptes.0')));
    }

    public function test_self_protection_and_role_scoping(): void
    {
        $admin = $this->signIn('admin');
        $path = '/api/comptes/admin/'.$admin->id;
        $this->putJson($path, ['login_enabled' => false])->assertStatus(409);
        $this->deleteJson($path)->assertStatus(409);
        $this->assertTrue($admin->fresh()->login_enabled);
        $teacher = User::factory()->create(['role' => 'enseignant']);
        $this->deleteJson('/api/comptes/admin/'.$teacher->id)->assertNotFound();
        $this->putJson('/api/comptes/responsable/'.$admin->id, ['username' => 'x'])->assertNotFound();
        $this->postJson('/api/comptes/enseignant', [])->assertNotFound();
        $this->putJson($path, ['username' => 'x', 'role' => 'responsable'])->assertUnprocessable();
    }

    public function test_account_can_be_renamed_disabled_reactivated_and_deleted(): void
    {
        $this->signIn('admin');
        $target = User::factory()->create(['role' => 'admin']);
        $target->createToken('old');
        $url = '/api/comptes/admin/'.$target->id;
        $this->putJson($url, ['username' => 'nouvel-identifiant'])->assertOk()->assertJsonPath('compte.username', 'nouvel-identifiant');
        $this->putJson($url, ['login_enabled' => false])->assertOk()->assertJsonPath('compte.login_enabled', false);
        $this->assertEquals(0, $target->tokens()->count());
        $this->assertEquals(1, $target->fresh()->auth_version);
        $this->putJson($url, ['login_enabled' => true])->assertOk()->assertJsonPath('compte.login_enabled', true);
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $target->id]);
    }

    public function test_even_cancelled_bookings_prevent_deleting_the_creator(): void
    {
        $this->signIn('admin');
        $target = User::factory()->create(['role' => 'responsable']);
        $room = Salle::create(['nom' => 'A', 'capacite' => 20, 'localisation' => 'A', 'statut' => 'disponible']);
        $teacher = Enseignant::create(['nom' => 'Ali', 'prenom' => 'Sara', 'email' => 'sara@example.test']);
        $course = Cours::create(['nom' => 'Math']);
        Reservation::create(['user_id' => $target->id, 'enseignant_id' => $teacher->id, 'cours_id' => $course->id,
            'salle_id' => $room->id, 'date' => '2026-11-24', 'heure_debut' => '09:00', 'heure_fin' => '10:00', 'statut' => 'annulee']);
        $this->deleteJson('/api/comptes/responsable/'.$target->id)->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertDatabaseCount('reservations', 1);
    }
}
