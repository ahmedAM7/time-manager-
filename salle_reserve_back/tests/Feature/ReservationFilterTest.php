<?php

namespace Tests\Feature;

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;
    private Salle $room;
    private Salle $otherRoom;
    private Enseignant $teacher;
    private Enseignant $otherTeacher;
    private Cours $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creator = User::factory()->create(['role' => 'admin']);
        $this->room = Salle::create(['nom' => 'A', 'capacite' => 30, 'localisation' => 'A', 'statut' => 'disponible']);
        $this->otherRoom = Salle::create(['nom' => 'B', 'capacite' => 30, 'localisation' => 'B', 'statut' => 'disponible']);
        $this->teacher = Enseignant::create(['nom' => 'Doe', 'prenom' => 'Jane', 'email' => 'jane@example.test']);
        $this->otherTeacher = Enseignant::create(['nom' => 'Smith', 'prenom' => 'John', 'email' => 'john@example.test']);
        $this->course = Cours::create(['nom' => 'Math']);
    }

    private function loginAs(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken($user->createToken('filter-test')->plainTextToken);
    }

    private function reservation(array $attributes = []): Reservation
    {
        return Reservation::create(array_merge([
            'salle_id' => $this->room->id, 'enseignant_id' => $this->teacher->id,
            'cours_id' => $this->course->id, 'user_id' => $this->creator->id,
            'date' => '2027-05-10', 'heure_debut' => '09:00', 'heure_fin' => '10:00', 'statut' => 'confirmee',
        ], $attributes));
    }

    public static function roles(): array
    {
        return [['admin'], ['responsable'], ['enseignant']];
    }

    /** @dataProvider roles */
    public function test_filters_work_for_all_roles_and_preserve_teacher_privacy(string $role): void
    {
        $this->loginAs($role);
        $matching = $this->reservation(['statut' => 'annulee']);
        $this->reservation(['salle_id' => $this->otherRoom->id]);
        $this->reservation(['enseignant_id' => $this->otherTeacher->id]);
        $this->reservation(['date' => '2027-05-11']);
        $url = '/api/reservations?'.http_build_query([
            'start_date' => '2027-05-10', 'end_date' => '2027-05-10',
            'salle_id' => $this->room->id, 'enseignant_id' => $this->teacher->id, 'statut' => 'annulee',
        ]);
        $response = $this->getJson($url)->assertOk()->assertJsonCount(1, 'reservations')
            ->assertJsonPath('reservations.0.id', $matching->id)->assertJsonPath('pagination.total', 1);
        if ($role === 'enseignant') {
            $response->assertJsonMissingPath('reservations.0.enseignant.email')
                ->assertJsonMissingPath('reservations.0.enseignant.user_id');
        }
    }

    public function test_individual_filters_and_inclusive_date_bounds(): void
    {
        $this->loginAs('admin');
        $this->reservation(['date' => '2027-05-09', 'statut' => 'annulee', 'salle_id' => $this->otherRoom->id]);
        $this->reservation(['date' => '2027-05-10']);
        $this->reservation(['date' => '2027-05-11', 'enseignant_id' => $this->otherTeacher->id]);
        $this->getJson('/api/reservations')->assertOk()->assertJsonCount(3, 'reservations');
        $this->getJson('/api/reservations?start_date=2027-05-10')->assertOk()->assertJsonCount(2, 'reservations');
        $this->getJson('/api/reservations?end_date=2027-05-10')->assertOk()->assertJsonCount(2, 'reservations');
        $this->getJson('/api/reservations?start_date=2027-05-10&end_date=2027-05-11')->assertOk()->assertJsonCount(2, 'reservations');
        $this->getJson('/api/reservations?statut=annulee')->assertOk()->assertJsonCount(1, 'reservations');
        $this->getJson('/api/reservations?statut=confirmee')->assertOk()->assertJsonCount(2, 'reservations');
        $this->getJson('/api/reservations?salle_id='.$this->otherRoom->id)->assertOk()->assertJsonCount(1, 'reservations');
        $this->getJson('/api/reservations?enseignant_id='.$this->otherTeacher->id)->assertOk()->assertJsonCount(1, 'reservations');
        $this->getJson('/api/reservations?start_date=2028-01-01')->assertOk()->assertJsonCount(0, 'reservations')->assertJsonPath('pagination.total', 0);
    }

    public function test_filters_apply_before_pagination_and_links_retain_them(): void
    {
        $this->loginAs('admin');
        for ($i = 1; $i <= 5; $i++) {
            $this->reservation(['date' => '2027-05-'.sprintf('%02d', $i)]);
        }
        $this->reservation(['statut' => 'annulee']);
        $first = $this->getJson('/api/reservations?start_date=2027-05-01&statut=confirmee&per_page=2')
            ->assertOk()->assertJsonCount(2, 'reservations')->assertJsonPath('pagination.total', 5)
            ->assertJsonPath('pagination.last_page', 3)->assertJsonPath('reservations.0.date', '2027-05-01');
        $next = $first->json('pagination.next_page_url');
        foreach (['start_date=2027-05-01', 'statut=confirmee', 'per_page=2'] as $part) {
            $this->assertStringContainsString($part, $next);
        }
        $this->getJson($next)->assertOk()->assertJsonCount(2, 'reservations')
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.total', 5)
            ->assertJsonPath('reservations.0.date', '2027-05-03');
    }

    /** @dataProvider invalidFilters */
    public function test_invalid_filters_are_rejected(string $query, string $field): void
    {
        $this->loginAs('admin');
        $this->getJson('/api/reservations?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidFilters(): array
    {
        return [
            ['start_date=', 'start_date'], ['end_date=2027-02-30', 'end_date'],
            ['start_date=2027-05-11&end_date=2027-05-10', 'end_date'],
            ['start_date[]=2027-05-10', 'start_date'], ['salle_id=0', 'salle_id'],
            ['salle_id=999999', 'salle_id'], ['salle_id[]=1', 'salle_id'],
            ['enseignant_id=abc', 'enseignant_id'], ['enseignant_id=999999', 'enseignant_id'],
            ['statut=', 'statut'], ['statut=unknown', 'statut'],
            ['statut=confirmee&per_page=51', 'per_page'],
        ];
    }

    public function test_guest_cannot_filter_reservations(): void
    {
        $this->getJson('/api/reservations?statut=confirmee')->assertUnauthorized();
    }
}
