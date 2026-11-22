<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnseignantSearchTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('search-test')->plainTextToken);
    }

    private function teacher(string $nom, string $prenom, string $email): Enseignant
    {
        return Enseignant::create(compact('nom', 'prenom', 'email'));
    }

    public static function roles(): array
    {
        return [['admin'], ['responsable'], ['enseignant']];
    }

    /** @dataProvider roles */
    public function test_roles_can_search_partial_and_two_word_names(string $role): void
    {
        $this->loginAs($role);
        $teacher = $this->teacher('Benali', 'Sara', 'unique@example.test');
        $this->teacher('Other', 'Person', 'other@example.test');

        foreach (['benal', 'sar', 'Sara Benali', 'Benali Sara', 'Sar Ben', 'Sara   Benali'] as $term) {
            $response = $this->getJson('/api/enseignants?'.http_build_query(['search' => $term]))
                ->assertOk()->assertJsonCount(1, 'enseignants')
                ->assertJsonPath('enseignants.0.id', $teacher->id);
            if ($role === 'enseignant') {
                $response->assertJsonMissingPath('enseignants.0.email')->assertJsonMissingPath('enseignants.0.user_id');
            }
        }
    }

    /** @dataProvider privilegedRoles */
    public function test_privileged_roles_can_search_email(string $role): void
    {
        $this->loginAs($role);
        $teacher = $this->teacher('Benali', 'Sara', 'secret.address@example.test');
        $this->getJson('/api/enseignants?search=secret.address')->assertOk()
            ->assertJsonCount(1, 'enseignants')->assertJsonPath('enseignants.0.id', $teacher->id)
            ->assertJsonPath('enseignants.0.email', 'secret.address@example.test');
    }

    public static function privilegedRoles(): array
    {
        return [['admin'], ['responsable']];
    }

    public function test_teacher_cannot_infer_email_from_search_results_or_totals(): void
    {
        $this->loginAs('enseignant');
        $this->teacher('Benali', 'Sara', 'secret.address@example.test');
        foreach (['secret.address', 'secret.address@example.test'] as $term) {
            $this->getJson('/api/enseignants?'.http_build_query(['search' => $term]))
                ->assertOk()->assertJsonCount(0, 'enseignants')->assertJsonPath('pagination.total', 0);
        }
    }

    public function test_wildcards_and_zero_are_literal(): void
    {
        $this->loginAs('admin');
        $this->teacher('A%B', 'Test', 'a@example.test');
        $this->teacher('A_B', 'Test', 'b@example.test');
        $this->teacher('A!B', 'Test', 'c@example.test');
        $this->teacher('A0B', 'Test', 'd@example.test');
        $this->teacher('AXB', 'Test', 'e@example.test');
        foreach (['A%B', 'A_B', 'A!B', '0'] as $term) {
            $this->getJson('/api/enseignants?'.http_build_query(['search' => $term]))
                ->assertOk()->assertJsonCount(1, 'enseignants')
                ->assertJsonPath('enseignants.0.nom', $term === '0' ? 'A0B' : $term);
        }
    }

    public function test_search_is_applied_before_pagination_and_links_keep_query(): void
    {
        $this->loginAs('admin');
        for ($i = 1; $i <= 6; $i++) {
            $this->teacher('Match '.sprintf('%02d', $i), 'Name', 'match'.$i.'@example.test');
        }
        $this->teacher('Other', 'Name', 'other@example.test');
        $first = $this->getJson('/api/enseignants?search=Match&per_page=2')->assertOk()
            ->assertJsonCount(2, 'enseignants')->assertJsonPath('pagination.total', 6)
            ->assertJsonPath('pagination.last_page', 3)->assertJsonPath('enseignants.0.nom', 'Match 01');
        $next = $first->json('pagination.next_page_url');
        $this->assertStringContainsString('search=Match', $next);
        $this->assertStringContainsString('per_page=2', $next);
        $this->getJson($next)->assertOk()->assertJsonCount(2, 'enseignants')
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.total', 6)
            ->assertJsonPath('enseignants.0.nom', 'Match 03');
    }

    /** @dataProvider invalidSearches */
    public function test_invalid_searches_are_rejected(string $query, string $field): void
    {
        $this->loginAs('admin');
        $this->getJson('/api/enseignants?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidSearches(): array
    {
        return [
            ['search=', 'search'],
            ['search=%20%20', 'search'],
            ['search[]=Sara', 'search'],
            ['search='.str_repeat('a', 256), 'search'],
            ['search=Sara&per_page=51', 'per_page'],
        ];
    }

    public function test_guests_cannot_search(): void
    {
        $this->getJson('/api/enseignants?search=Sara')->assertUnauthorized();
    }
}
