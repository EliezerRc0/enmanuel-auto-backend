<?php

namespace Tests\Feature;

use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function interval(array $overrides = []): array
    {
        return array_merge([
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'slot_duration_minutes' => 60,
        ], $overrides);
    }

    public function test_a_seller_manages_their_own_intervals(): void
    {
        $seller = Seller::factory()->create();
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/sellers/'.$seller->id.'/availability';

        $created = $this->actingAs($actor)->postJson($url, $this->interval())->assertCreated();
        $id = $created->json('data.id');

        $this->actingAs($actor)->getJson($url)->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($actor)->patchJson($url.'/'.$id, $this->interval(['end_time' => '13:00']))
            ->assertOk()
            ->assertJsonPath('data.end_time', '13:00');
        $this->actingAs($actor)->deleteJson($url.'/'.$id)->assertOk();

        $this->assertDatabaseCount('seller_availability', 0);
    }

    public function test_an_interval_must_end_after_it_starts(): void
    {
        $seller = Seller::factory()->create();

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sellers/'.$seller->id.'/availability', $this->interval(['end_time' => '08:00']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('end_time');
    }

    public function test_a_seller_cannot_manage_the_schedule_of_another_seller(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/sellers/'.$other->id.'/availability';

        $this->actingAs($actor)->getJson($url)->assertNotFound();
        $this->actingAs($actor)->postJson($url, $this->interval())->assertNotFound();

        $interval = SellerAvailability::create(array_merge(['seller_id' => $other->id, 'is_active' => true], $this->interval()));

        $this->actingAs($actor)->patchJson($url.'/'.$interval->id, $this->interval())->assertNotFound();
        $this->actingAs($actor)->deleteJson($url.'/'.$interval->id)->assertNotFound();
    }

    public function test_an_admin_manages_the_schedule_of_their_dealership(): void
    {
        $dealership = Dealership::factory()->create();
        $admin = User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'admin'])->id,
            'dealership_id' => $dealership->id,
        ])->fresh();
        $own = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $foreign = Seller::factory()->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/sellers/'.$own->id.'/availability', $this->interval())
            ->assertCreated();
        $this->actingAs($admin)->getJson('/api/v1/admin/sellers/'.$foreign->id.'/availability')
            ->assertNotFound();
    }

    public function test_postgresql_rejects_two_active_intervals_that_overlap(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The exclusion constraint is implemented in PostgreSQL.');
        }

        $seller = Seller::factory()->create();
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/sellers/'.$seller->id.'/availability';

        $this->actingAs($actor)->postJson($url, $this->interval())->assertCreated();

        $this->actingAs($actor)->postJson($url, $this->interval(['start_time' => '11:00', 'end_time' => '13:00']))
            ->assertStatus(409);
    }

    public function test_a_seller_manages_their_own_exceptions(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/sellers/'.$seller->id.'/availability-exceptions';

        $created = $this->actingAs($actor)->postJson($url, [
            'start_at' => '2027-01-04T14:00:00Z',
            'end_at' => '2027-01-04T18:00:00Z',
            'reason' => 'Vacation',
        ])->assertCreated()->assertJsonPath('data.reason', 'Vacation');

        $this->actingAs($actor)->getJson($url)->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($actor)->deleteJson($url.'/'.$created->json('data.id'))->assertOk();
        $this->assertDatabaseCount('seller_availability_exceptions', 0);

        $this->actingAs($actor)->getJson('/api/v1/admin/sellers/'.$other->id.'/availability-exceptions')
            ->assertNotFound();
    }

    public function test_an_exception_must_end_after_it_starts(): void
    {
        $seller = Seller::factory()->create();

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sellers/'.$seller->id.'/availability-exceptions', [
                'start_at' => '2027-01-04T18:00:00Z',
                'end_at' => '2027-01-04T14:00:00Z',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('end_at');
    }

    public function test_availability_administration_requires_authentication(): void
    {
        $seller = Seller::factory()->create();

        $this->getJson('/api/v1/admin/sellers/'.$seller->id.'/availability')->assertUnauthorized();
        $this->postJson('/api/v1/admin/sellers/'.$seller->id.'/availability', $this->interval())->assertUnauthorized();
    }
}
