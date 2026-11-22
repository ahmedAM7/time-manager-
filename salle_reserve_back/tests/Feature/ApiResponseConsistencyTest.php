<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiResponseConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_authentication_errors_are_json_without_accept_header(): void
    {
        $this->get('/api/cours')->assertUnauthorized()->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_validation_errors_are_json_with_field_details_without_accept_header(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('test')->plainTextToken)->post('/api/cours', [])->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')->assertJsonStructure(['message', 'errors' => ['nom']]);
    }

    public function test_missing_api_resources_and_routes_have_clear_json_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('test')->plainTextToken)->put('/api/cours/99999', ['nom' => 'Test'])
            ->assertNotFound()->assertJsonPath('message', 'Ressource introuvable.');
        $this->get('/api/unknown-route')->assertNotFound()->assertJsonPath('message', 'Ressource introuvable.');
    }

    public function test_forbidden_and_method_errors_remain_json_with_appropriate_statuses(): void
    {
        $teacher = User::factory()->create(['role' => 'enseignant']);
        $this->withToken($teacher->createToken('test')->plainTextToken)->post('/api/cours', ['nom' => 'Test'])
            ->assertForbidden()->assertHeader('Content-Type', 'application/json')->assertJsonStructure(['message']);
        $this->put('/api/cours')->assertStatus(405)->assertHeader('Allow')
            ->assertHeader('Content-Type', 'application/json')->assertJsonStructure(['message']);
    }

    public function test_course_action_messages_and_existing_fields_are_preserved(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('test')->plainTextToken)->postJson('/api/cours', ['nom' => 'Math'])
            ->assertCreated()->assertJsonPath('message', 'Cours créé avec succès.')
            ->assertJsonPath('cours.nom', 'Math');
        $course = Cours::where('nom', 'Math')->firstOrFail();
        $this->putJson('/api/cours/'.$course->id, ['nom' => 'Physics'])
            ->assertOk()->assertJsonPath('message', 'Cours modifié avec succès.')
            ->assertJsonPath('cours.nom', 'Physics');
        $this->deleteJson('/api/cours/'.$course->id)->assertOk()
            ->assertJsonPath('message', 'Cours supprimé avec succès.');
    }

    public function test_session_login_has_success_message_and_logout_still_has_no_content(): void
    {
        $user = User::factory()->create(['password' => Hash::make('my-password')]);
        $headers = ['Origin' => 'http://localhost:3000', 'Accept' => 'application/json'];
        $this->postJson('/api/session/login', ['username' => $user->username, 'password' => 'my-password'], $headers)
            ->assertOk()->assertJsonPath('message', 'Login successful')->assertJsonPath('user.id', $user->id);
        $this->postJson('/api/session/logout', [], $headers)->assertNoContent();
    }
}
