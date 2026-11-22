<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoursSearchTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('search-test')->plainTextToken);
    }

    public static function roles(): array
    {
        return [['admin'], ['responsable'], ['enseignant']];
    }

    /** @dataProvider roles */
    public function test_all_roles_can_search_partial_course_names(string $role): void
    {
        $this->loginAs($role);
        $match = Cours::create(['nom' => 'Mathematics']);
        Cours::create(['nom' => 'Physics', 'description' => 'Includes mathematics']);
        $this->getJson('/api/cours?search=math')->assertOk()->assertJsonCount(1, 'cours')
            ->assertJsonPath('cours.0.id', $match->id)->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/cours?search=missing')->assertOk()->assertJsonCount(0, 'cours')
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_search_precedes_pagination_and_links_keep_the_query(): void
    {
        $this->loginAs('admin');
        for ($i = 1; $i <= 6; $i++) {
            Cours::create(['nom' => 'Math '.sprintf('%02d', $i)]);
        }
        Cours::create(['nom' => 'Physics']);
        $first = $this->getJson('/api/cours?search=Math&per_page=2')->assertOk()
            ->assertJsonCount(2, 'cours')->assertJsonPath('pagination.total', 6)
            ->assertJsonPath('pagination.last_page', 3)->assertJsonPath('cours.0.nom', 'Math 01');
        $next = $first->json('pagination.next_page_url');
        $this->assertStringContainsString('search=Math', $next);
        $this->assertStringContainsString('per_page=2', $next);
        $this->getJson($next)->assertOk()->assertJsonCount(2, 'cours')
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.total', 6)
            ->assertJsonPath('cours.0.nom', 'Math 03');
    }

    public function test_zero_and_sql_wildcards_are_literal(): void
    {
        $this->loginAs('admin');
        foreach (['A%B', 'A_B', 'A!B', 'A0B', 'AXB'] as $name) {
            Cours::create(['nom' => $name]);
        }
        foreach (['A%B', 'A_B', 'A!B', '0'] as $term) {
            $this->getJson('/api/cours?'.http_build_query(['search' => $term]))->assertOk()
                ->assertJsonCount(1, 'cours')->assertJsonPath('cours.0.nom', $term === '0' ? 'A0B' : $term);
        }
    }

    /** @dataProvider invalidSearches */
    public function test_invalid_search_and_pagination_are_rejected(string $query, string $field): void
    {
        $this->loginAs('admin');
        $this->getJson('/api/cours?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidSearches(): array
    {
        return [
            ['search=', 'search'],
            ['search=%20%20', 'search'],
            ['search[]=Math', 'search'],
            ['search='.str_repeat('a', 256), 'search'],
            ['search=Math&per_page=51', 'per_page'],
        ];
    }

    public function test_guest_cannot_search(): void
    {
        $this->getJson('/api/cours?search=Math')->assertUnauthorized();
    }
}
