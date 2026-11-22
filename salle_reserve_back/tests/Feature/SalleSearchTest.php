<?php

namespace Tests\Feature;

use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalleSearchTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('test')->plainTextToken);
    }

    private function room(string $nom, string $localisation, int $capacity, string $status = 'disponible'): Salle
    {
        return Salle::create([
            'nom' => $nom, 'localisation' => $localisation,
            'capacite' => $capacity, 'statut' => $status,
        ]);
    }

    /** @dataProvider roles */
    public function test_all_roles_can_search_by_name_or_location(string $role): void
    {
        $this->loginAs($role);
        $nameMatch = $this->room('Alpha', 'Bloc B', 30);
        $locationMatch = $this->room('Gamma', 'Bloc Alpha', 20);
        $this->room('Beta', 'Bloc B', 40);

        $response = $this->getJson('/api/salles?search=alpha')->assertOk()
            ->assertJsonCount(2, 'salles')->assertJsonPath('pagination.total', 2);
        $this->assertEqualsCanonicalizing([$nameMatch->id, $locationMatch->id], array_column($response->json('salles'), 'id'));
    }

    public static function roles(): array
    {
        return [['admin'], ['responsable'], ['enseignant']];
    }

    public function test_search_status_and_minimum_capacity_are_combined_before_pagination(): void
    {
        $this->loginAs('admin');
        for ($i = 1; $i <= 12; $i++) {
            $this->room('Room '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Bloc A', 30 + $i);
        }
        $this->room('Bloc A maintenance', 'Elsewhere', 40, 'maintenance');
        $this->room('Small', 'Bloc A', 10);
        $this->room('Other', 'Bloc B', 50);

        $url = '/api/salles?search=Bloc%20A&statut=disponible&min_capacite=30&per_page=5';
        $first = $this->getJson($url)->assertOk()->assertJsonCount(5, 'salles')
            ->assertJsonPath('pagination.total', 12)->assertJsonPath('pagination.last_page', 3)
            ->assertJsonPath('salles.0.nom', 'Room 01');
        $next = $first->json('pagination.next_page_url');
        $this->assertStringContainsString('search=Bloc', $next);
        $this->assertStringContainsString('statut=disponible', $next);
        $this->assertStringContainsString('min_capacite=30', $next);
        $this->getJson($next)->assertOk()->assertJsonCount(5, 'salles')
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.total', 12)
            ->assertJsonPath('salles.0.nom', 'Room 06');
        $this->getJson($url.'&page=3')->assertOk()->assertJsonCount(2, 'salles')
            ->assertJsonPath('pagination.total', 12);
    }

    public function test_status_and_minimum_capacity_can_be_used_independently(): void
    {
        $this->loginAs('responsable');
        $this->room('Small', 'A', 10);
        $this->room('Large', 'A', 50, 'maintenance');
        $this->room('Closed', 'B', 50, 'inactive');
        $this->getJson('/api/salles?statut=maintenance')->assertOk()->assertJsonCount(1, 'salles')
            ->assertJsonPath('salles.0.nom', 'Large');
        $this->getJson('/api/salles?min_capacite=50')->assertOk()->assertJsonCount(2, 'salles');
        $this->getJson('/api/salles?min_capacite=51')->assertOk()->assertJsonCount(0, 'salles')
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_search_handles_zero_and_treats_sql_wildcards_as_literal_text(): void
    {
        $this->loginAs('admin');
        $this->room('Room 0', 'A', 10);
        $this->room('Room 100%', 'A', 10);
        $this->room('Room A_B', 'A', 10);
        $this->room('Room AB', 'A', 10);
        $this->room('Room A!B', 'A', 10);

        $this->getJson('/api/salles?search=0')->assertOk()->assertJsonCount(2, 'salles');
        $this->getJson('/api/salles?search=%25')->assertOk()->assertJsonCount(1, 'salles')
            ->assertJsonPath('salles.0.nom', 'Room 100%');
        $this->getJson('/api/salles?search=A_B')->assertOk()->assertJsonCount(1, 'salles')
            ->assertJsonPath('salles.0.nom', 'Room A_B');
        $this->getJson('/api/salles?search=A%21B')->assertOk()->assertJsonCount(1, 'salles')
            ->assertJsonPath('salles.0.nom', 'Room A!B');
    }

    /** @dataProvider invalidFilters */
    public function test_invalid_filters_return_validation_errors(string $query, string $field): void
    {
        $this->loginAs('admin');
        $this->getJson('/api/salles?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidFilters(): array
    {
        return [
            'empty search' => ['search=', 'search'],
            'search array' => ['search[]=room', 'search'],
            'search too long' => ['search='.str_repeat('a', 256), 'search'],
            'invalid status' => ['statut=unknown', 'statut'],
            'empty status' => ['statut=', 'statut'],
            'zero capacity' => ['min_capacite=0', 'min_capacite'],
            'negative capacity' => ['min_capacite=-1', 'min_capacite'],
            'decimal capacity' => ['min_capacite=1.5', 'min_capacite'],
            'non-numeric capacity' => ['min_capacite=abc', 'min_capacite'],
            'too large capacity' => ['min_capacite=4294967296', 'min_capacite'],
            'invalid page with filter' => ['statut=disponible&per_page=51', 'per_page'],
        ];
    }

    public function test_unauthenticated_search_is_rejected(): void
    {
        $this->getJson('/api/salles?search=Bloc')->assertUnauthorized();
    }
}
