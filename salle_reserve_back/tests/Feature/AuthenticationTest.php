<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function spaHeaders(): array
    {
        return ['Origin' => 'http://localhost:3000', 'Accept' => 'application/json'];
    }

    public function test_user_can_sign_in_with_username_and_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('my-password')]);
        $this->postJson('/api/session/login', ['username' => $user->username, 'password' => 'my-password'], $this->spaHeaders())
            ->assertOk()->assertJsonPath('user.username', $user->username)
            ->assertJsonMissingPath('user.password')->assertJsonMissingPath('token');
        $this->assertAuthenticatedAs($user, 'web');
        Auth::forgetGuards();
        $this->getJson('/api/user', $this->spaHeaders())->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_wrong_credentials_and_invalid_input_are_rejected(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-password')]);
        $this->postJson('/api/session/login', ['username' => $user->username, 'password' => 'wrong'], $this->spaHeaders())
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertGuest('web');
        $this->postJson('/api/session/login', [], $this->spaHeaders())->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'password']);
    }

    public function test_guest_cannot_access_protected_routes(): void
    {
        $this->getJson('/api/user', $this->spaHeaders())->assertUnauthorized();
        $this->getJson('/api/dashboard/admin', $this->spaHeaders())->assertUnauthorized();
    }

    public function test_roles_are_enforced_on_the_server(): void
    {
        foreach (['admin', 'responsable', 'enseignant'] as $role) {
            $user = User::factory()->create(['role' => $role])->fresh();
            foreach (['admin', 'responsable', 'enseignant'] as $target) {
                $response = $this->actingAs($user)->getJson('/api/dashboard/'.$target, $this->spaHeaders());
                $response->assertStatus($role === $target ? 200 : 403);
            }
        }
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->postJson('/api/session/logout', [], $this->spaHeaders())->assertNoContent();
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->getJson('/api/user', $this->spaHeaders())->assertUnauthorized();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/session/login', ['username' => 'unknown', 'password' => 'wrong'], $this->spaHeaders())
                ->assertUnprocessable();
        }
        $this->postJson('/api/login', ['username' => 'unknown', 'password' => 'wrong'])
            ->assertTooManyRequests();
    }

    public function test_token_login_authorization_and_logout(): void
    {
        $user = User::factory()->create(['role' => 'enseignant', 'password' => Hash::make('my-password')]);
        $response = $this->postJson('/api/login', ['username' => $user->username, 'password' => 'my-password'])
            ->assertOk()->assertJsonPath('user.username', $user->username)->assertJsonMissingPath('user.password');
        $token = $response->json('token');
        $this->assertNotEmpty($token);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/dashboard/admin')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/dashboard/enseignant')->assertOk();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_logout_endpoints_do_not_confuse_sessions_and_tokens(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/session/logout')->assertUnauthorized();
        Auth::forgetGuards();
        $this->actingAs($user->fresh(), 'web')->postJson('/api/logout', [], $this->spaHeaders())->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_session_login_requires_a_first_party_request(): void
    {
        $this->postJson('/api/session/login', ['username' => 'someone', 'password' => 'password'])
            ->assertStatus(400);
    }

    public function test_initial_admin_is_created_once_with_a_hashed_password(): void
    {
        $this->artisan('user:create-initial-admin')
            ->expectsQuestion('Administrator username', 'first-admin')
            ->expectsQuestion('Administrator last name', 'Benali')
            ->expectsQuestion('Administrator first name', 'Sara')
            ->expectsQuestion('Administrator password (at least 8 characters)', 'secure-password')
            ->expectsQuestion('Confirm password', 'secure-password')
            ->assertExitCode(0);

        $admin = User::where('username', 'first-admin')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('secure-password', $admin->password));
        $this->artisan('user:create-initial-admin')->assertExitCode(1);
    }
}
