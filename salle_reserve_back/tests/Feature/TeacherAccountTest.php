<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherAccountTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);
    }

    private function payload(): array
    {
        return ['nom' => 'Benali', 'prenom' => 'Sara', 'email' => 'sara@example.test', 'username' => 'sara', 'password' => 'temporary123', 'password_confirmation' => 'temporary123'];
    }

    public function test_admin_creates_linked_account_and_teacher_must_change_password(): void
    {
        $this->loginAs('admin');
        $response = $this->postJson('/api/enseignants', $this->payload())->assertCreated()->assertJsonMissingPath('enseignant.password');
        $teacher = Enseignant::findOrFail($response->json('enseignant.id'));
        $account = User::findOrFail($teacher->user_id);
        $this->assertTrue(Hash::check('temporary123', $account->password));
        $this->assertTrue($account->must_change_password);
        $this->assertSame('enseignant', $account->role);
        Auth::forgetGuards();
        $token = $this->postJson('/api/login', ['username' => 'sara', 'password' => 'temporary123'])->assertOk()
            ->assertJsonPath('user.must_change_password', true)->json('token');
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/cours')->assertForbidden()->assertJsonPath('password_change_required', true);
        $this->postJson('/api/password', ['current_password' => 'wrong', 'password' => 'permanent123', 'password_confirmation' => 'permanent123'])->assertUnprocessable();
        $this->postJson('/api/password', ['current_password' => 'temporary123', 'password' => 'permanent123', 'password_confirmation' => 'permanent123'])->assertOk();
        $this->assertFalse($account->fresh()->must_change_password);
        $this->assertTrue(Hash::check('permanent123', $account->fresh()->password));
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/cours')->assertUnauthorized();
        Auth::forgetGuards();
        $this->postJson('/api/login', ['username' => 'sara', 'password' => 'temporary123'])->assertUnprocessable();
        Auth::forgetGuards();
        $new = $this->postJson('/api/login', ['username' => 'sara', 'password' => 'permanent123'])->assertOk()->json('token');
        Auth::forgetGuards();
        $this->withToken($new)->getJson('/api/cours')->assertOk();
    }

    public function test_duplicate_username_or_invalid_password_does_not_create_profile(): void
    {
        $this->loginAs('admin');
        User::factory()->create(['username' => 'sara']);
        $this->postJson('/api/enseignants', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertDatabaseMissing('enseignants', ['email' => 'sara@example.test']);
        $payload = $this->payload(); $payload['username'] = 'new-user'; $payload['password_confirmation'] = 'different';
        $this->postJson('/api/enseignants', $payload)->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseMissing('users', ['username' => 'new-user']);
    }

    public function test_admin_can_add_account_to_existing_active_unlinked_profile(): void
    {
        $this->loginAs('admin');
        $teacher = Enseignant::create(['nom' => 'Benali', 'prenom' => 'Sara', 'email' => 'sara@example.test']);
        $this->postJson('/api/enseignants/'.$teacher->id.'/account', $this->payload())->assertCreated();
        $this->assertNotNull($teacher->fresh()->user_id);
        $this->postJson('/api/enseignants/'.$teacher->id.'/account', array_merge($this->payload(), ['username' => 'other']))->assertStatus(409);
        $this->assertDatabaseMissing('users', ['username' => 'other']);
    }

    public function test_non_admin_cannot_create_teacher_accounts(): void
    {
        $this->loginAs('responsable');
        $teacher = Enseignant::create(['nom' => 'Benali', 'prenom' => 'Sara', 'email' => 'sara@example.test']);
        $this->postJson('/api/enseignants/'.$teacher->id.'/account', $this->payload())->assertForbidden();
        $this->postJson('/api/enseignants', $this->payload())->assertForbidden();
        $this->assertDatabaseMissing('users', ['username' => 'sara']);
    }

    public function test_browser_session_must_change_password_and_stays_signed_in_after_change(): void
    {
        $this->loginAs('admin');
        $this->postJson('/api/enseignants', $this->payload())->assertCreated();
        $this->withHeaders(['Authorization' => '']);
        Auth::forgetGuards();
        $headers = ['Origin' => 'http://localhost:3000', 'Accept' => 'application/json'];
        $this->postJson('/api/session/login', ['username' => 'sara', 'password' => 'temporary123'], $headers)
            ->assertOk()->assertJsonPath('user.must_change_password', true);
        Auth::forgetGuards();
        $this->getJson('/api/user', $headers)->assertOk()->assertJsonPath('must_change_password', true);
        $this->getJson('/api/enseignants', $headers)->assertForbidden();
        $this->postJson('/api/password', ['current_password' => 'temporary123', 'password' => 'newpassword123', 'password_confirmation' => 'newpassword123'], $headers)->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/user', $headers)->assertOk()->assertJsonPath('must_change_password', false);
        $this->getJson('/api/enseignants', $headers)->assertOk()->assertJsonMissingPath('enseignants.0.email')->assertJsonMissingPath('enseignants.0.user_id');
    }
}
