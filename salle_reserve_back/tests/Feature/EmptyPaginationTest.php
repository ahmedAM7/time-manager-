<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmptyPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_lists_include_zero_total_and_null_bounds(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withToken($admin->createToken('test')->plainTextToken);
        foreach (['salles', 'enseignants', 'cours', 'reservations'] as $endpoint) {
            $this->getJson('/api/'.$endpoint)->assertOk()->assertJsonCount(0, $endpoint)
                ->assertJsonPath('pagination.total', 0)->assertJsonPath('pagination.current_page', 1)
                ->assertJsonPath('pagination.last_page', 1)->assertJsonPath('pagination.from', null)
                ->assertJsonPath('pagination.to', null)->assertJsonPath('pagination.next_page_url', null);
        }
    }
}
