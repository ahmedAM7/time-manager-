<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('pagination-test')->plainTextToken);

        for ($i = 1; $i <= 23; $i++) {
            $number = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $salle = Salle::create(['nom' => 'Room '.$number, 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
            $enseignant = Enseignant::create(['nom' => 'Teacher '.$number, 'prenom' => 'Test', 'email' => 'teacher'.$number.'@example.test']);
            $cours = Cours::create(['nom' => 'Course '.$number]);
            Reservation::create([
                'salle_id' => $salle->id, 'cours_id' => $cours->id, 'enseignant_id' => $enseignant->id,
                'user_id' => $admin->id, 'date' => '2027-05-01', 'heure_debut' => '09:00',
                'heure_fin' => '10:00', 'statut' => $i === 1 ? 'annulee' : 'confirmee',
            ]);
        }
    }

    public static function endpoints(): array
    {
        return [
            ['salles', 'salles'],
            ['enseignants', 'enseignants'],
            ['cours', 'cours'],
            ['reservations', 'reservations'],
        ];
    }

    /** @dataProvider endpoints */
    public function test_default_pages_have_ten_results_and_consistent_metadata(string $endpoint, string $key): void
    {
        $first = $this->getJson('/api/'.$endpoint)->assertOk()->assertJsonCount(10, $key)
            ->assertJsonPath('pagination.current_page', 1)->assertJsonPath('pagination.per_page', 10)
            ->assertJsonPath('pagination.total', 23)->assertJsonPath('pagination.last_page', 3)
            ->assertJsonPath('pagination.from', 1)->assertJsonPath('pagination.to', 10)
            ->assertJsonPath('pagination.previous_page_url', null);
        $this->assertStringContainsString('page=2', $first->json('pagination.next_page_url'));

        $second = $this->getJson('/api/'.$endpoint.'?page=2')->assertOk()->assertJsonCount(10, $key)
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.from', 11)
            ->assertJsonPath('pagination.to', 20);
        $third = $this->getJson('/api/'.$endpoint.'?page=3')->assertOk()->assertJsonCount(3, $key)
            ->assertJsonPath('pagination.current_page', 3)->assertJsonPath('pagination.from', 21)
            ->assertJsonPath('pagination.to', 23)->assertJsonPath('pagination.next_page_url', null);

        $ids = array_merge(array_column($first->json($key), 'id'), array_column($second->json($key), 'id'), array_column($third->json($key), 'id'));
        $this->assertCount(23, array_unique($ids));
    }

    /** @dataProvider endpoints */
    public function test_custom_page_sizes_and_out_of_range_pages(string $endpoint, string $key): void
    {
        $this->getJson('/api/'.$endpoint.'?per_page=50')->assertOk()->assertJsonCount(23, $key)
            ->assertJsonPath('pagination.per_page', 50)->assertJsonPath('pagination.last_page', 1);
        $second = $this->getJson('/api/'.$endpoint.'?per_page=5&page=2')->assertOk()->assertJsonCount(5, $key)
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.per_page', 5)
            ->assertJsonPath('pagination.from', 6)->assertJsonPath('pagination.to', 10);
        $this->assertStringContainsString('per_page=5', $second->json('pagination.next_page_url'));
        $this->getJson('/api/'.$endpoint.'?per_page=5&page=99')->assertOk()->assertJsonCount(0, $key)
            ->assertJsonPath('pagination.current_page', 99)->assertJsonPath('pagination.from', null)
            ->assertJsonPath('pagination.to', null)->assertJsonPath('pagination.total', 23);
    }

    /** @dataProvider endpoints */
    public function test_invalid_pagination_is_rejected(string $endpoint, string $key): void
    {
        foreach (['page=0', 'page=-1', 'page=1000001', 'page=999999999999999999', 'page=abc', 'page=1.5', 'page=', 'per_page=0', 'per_page=-1', 'per_page=51', 'per_page=abc', 'per_page=1.5', 'per_page='] as $query) {
            $field = str_starts_with($query, 'per_page') ? 'per_page' : 'page';
            $this->getJson('/api/'.$endpoint.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    /** @dataProvider endpoints */
    public function test_page_after_last_has_valid_pagination_metadata(string $endpoint, string $key): void
    {
        // Out-of-range pages are empty without deleting fixture data.
        $this->getJson('/api/'.$endpoint.'?page=4')->assertOk()->assertJsonCount(0, $key)
            ->assertJsonPath('pagination.from', null)->assertJsonPath('pagination.to', null);
    }

    public function test_teacher_privacy_and_reservation_history_are_preserved(): void
    {
        $teacher = User::factory()->create(['role' => 'enseignant']);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withToken($teacher->createToken('teacher')->plainTextToken);
        $this->getJson('/api/enseignants')->assertOk()
            ->assertJsonMissingPath('enseignants.0.email')->assertJsonMissingPath('enseignants.0.user_id');
        $this->getJson('/api/reservations')->assertOk()
            ->assertJsonPath('reservations.0.statut', 'annulee')
            ->assertJsonMissingPath('reservations.0.enseignant.email')
            ->assertJsonMissingPath('reservations.0.enseignant.user_id');
    }

    public function test_guests_cannot_access_paginated_lists(): void
    {
        $this->withHeaders(['Authorization' => '']);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        foreach (self::endpoints() as [$endpoint, $key]) {
            $this->getJson('/api/'.$endpoint)->assertUnauthorized();
        }
    }
}
