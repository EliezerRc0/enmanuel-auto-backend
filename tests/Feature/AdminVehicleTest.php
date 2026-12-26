<?php

namespace Tests\Feature;

use App\Enums\VehicleStatus;
use App\Models\Brand;
use App\Models\Dealership;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminVehicleTest extends TestCase
{
    use RefreshDatabase;

    private function model(string $brand = 'Toyota', string $model = 'Camry'): VehicleModel
    {
        return Brand::firstOrCreate(['name' => $brand])->models()->firstOrCreate(['name' => $model]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'vehicle_model_id' => $this->model()->id,
            'vin' => '1HGCM82633A004352',
            'stock_number' => 'A1',
            'year' => 2023,
            'price' => 24000,
            'mileage' => 12000,
            'condition' => 'used',
            'body_type' => 'sedan',
            'exterior_color' => 'white',
            'transmission' => 'automatic',
            'fuel_type' => 'gasoline',
            'drivetrain' => 'fwd',
        ], $overrides);
    }

    public function test_a_seller_creates_a_vehicle_owned_by_their_own_profile(): void
    {
        $seller = Seller::factory()->create();

        $response = $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/vehicles', $this->payload(['vin' => ' 1hgcm82633a004352 ']))
            ->assertCreated();

        $vehicle = Vehicle::findOrFail($response->json('data.id'));
        $this->assertSame($seller->id, $vehicle->seller_id);
        $this->assertSame($seller->dealership_id, $vehicle->dealership_id);
        $this->assertSame('1HGCM82633A004352', $vehicle->vin);
        $this->assertSame(VehicleStatus::Draft, $vehicle->status);
        $this->assertFalse($vehicle->is_published);
        $this->assertNull($vehicle->published_at);
        $this->assertNotEmpty($vehicle->slug);
        $this->assertDatabaseCount('vehicle_price_history', 0);
    }

    public function test_a_seller_cannot_create_a_vehicle_for_another_seller(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/vehicles', $this->payload(['seller_id' => $other->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('seller_id');
    }

    public function test_an_admin_can_only_assign_sellers_of_their_dealership(): void
    {
        $dealership = Dealership::factory()->create();
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'dealership_id' => $dealership->id])->fresh();
        $own = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $foreign = Seller::factory()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/vehicles', $this->payload(['seller_id' => $own->id]))
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/vehicles', $this->payload([
                'seller_id' => $foreign->id, 'vin' => '1HGCM82633A004353', 'stock_number' => 'A2',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('seller_id');
    }

    public function test_duplicated_vin_and_stock_number_are_rejected(): void
    {
        $seller = Seller::factory()->create();
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->postJson('/api/v1/admin/vehicles', $this->payload())->assertCreated();

        $this->actingAs($actor)
            ->postJson('/api/v1/admin/vehicles', $this->payload(['stock_number' => 'A2']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('vin');

        $this->actingAs($actor)
            ->postJson('/api/v1/admin/vehicles', $this->payload(['vin' => '1HGCM82633A004353']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('stock_number');
    }

    public function test_invalid_values_are_rejected_without_persisting(): void
    {
        $seller = Seller::factory()->create();
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->postJson('/api/v1/admin/vehicles', $this->payload(['price' => -1]))
            ->assertStatus(422)->assertJsonValidationErrors('price');
        $this->actingAs($actor)->postJson('/api/v1/admin/vehicles', $this->payload(['mileage' => -5]))
            ->assertStatus(422)->assertJsonValidationErrors('mileage');
        $this->actingAs($actor)->postJson('/api/v1/admin/vehicles', $this->payload(['vin' => 'SHORTVIN']))
            ->assertStatus(422)->assertJsonValidationErrors('vin');
        $this->actingAs($actor)->postJson('/api/v1/admin/vehicles', $this->payload(['condition' => 'almost_new']))
            ->assertStatus(422)->assertJsonValidationErrors('condition');

        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_a_trim_of_another_model_is_rejected(): void
    {
        $seller = Seller::factory()->create();
        $trim = $this->model('Honda', 'Accord')->trims()->create(['name' => 'EX']);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/vehicles', $this->payload(['vehicle_trim_id' => $trim->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('vehicle_trim_id');
    }

    public function test_the_general_update_does_not_accept_price_status_or_seller(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $feature = VehicleFeature::create(['name' => 'Sunroof']);
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->patchJson('/api/v1/admin/vehicles/'.$vehicle->id, ['price' => 1000])
            ->assertStatus(422)->assertJsonValidationErrors('price');
        $this->actingAs($actor)->patchJson('/api/v1/admin/vehicles/'.$vehicle->id, ['status' => 'sold'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($actor)->patchJson('/api/v1/admin/vehicles/'.$vehicle->id, ['seller_id' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors('seller_id');

        $this->actingAs($actor)
            ->patchJson('/api/v1/admin/vehicles/'.$vehicle->id, [
                'exterior_color' => 'black',
                'feature_ids' => [$feature->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.exterior_color', 'black');

        $this->assertSame('black', $vehicle->fresh()->exterior_color);
        $this->assertTrue($vehicle->features()->whereKey($feature->id)->exists());
    }

    public function test_a_vehicle_is_soft_deleted_and_leaves_the_listing(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->deleteJson('/api/v1/admin/vehicles/'.$vehicle->id)->assertOk();

        $this->assertSoftDeleted('vehicles', ['id' => $vehicle->id]);
        $this->actingAs($actor)->getJson('/api/v1/admin/vehicles')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($actor)->getJson('/api/v1/admin/vehicles/'.$vehicle->id)->assertNotFound();
    }

    public function test_status_transitions_are_validated(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'draft']);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/status';

        $this->actingAs($actor)->patchJson($url, ['status' => 'sold'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($actor)->patchJson($url, ['status' => 'available'])
            ->assertOk()->assertJsonPath('data.status', 'available');
        $this->actingAs($actor)->patchJson($url, ['status' => 'reserved'])
            ->assertOk()->assertJsonPath('data.status', 'reserved');
        $this->actingAs($actor)->patchJson($url, ['status' => 'draft'])
            ->assertStatus(422)->assertJsonValidationErrors('status');

        $this->assertSame(VehicleStatus::Reserved, $vehicle->fresh()->status);
    }

    public function test_an_unavailable_vehicle_is_unpublished(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create([
            'seller_id' => $seller->id, 'status' => 'available',
            'is_published' => true, 'published_at' => now(),
        ]);

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/vehicles/'.$vehicle->id.'/status', ['status' => 'unavailable'])
            ->assertOk();

        $vehicle->refresh();
        $this->assertFalse($vehicle->is_published);
        $this->assertNull($vehicle->published_at);
    }

    public function test_only_an_available_or_reserved_vehicle_can_be_published(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'draft']);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/publish';

        $this->actingAs($actor)->patchJson($url, ['is_published' => true])
            ->assertStatus(422)->assertJsonValidationErrors('is_published');

        $vehicle->update(['status' => 'available']);

        $this->actingAs($actor)->patchJson($url, ['is_published' => true])
            ->assertOk()->assertJsonPath('data.is_published', true);
        $this->assertNotNull($vehicle->fresh()->published_at);
        $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($actor)->patchJson($url, ['is_published' => false])
            ->assertOk()->assertJsonPath('data.is_published', false);
        $this->assertNull($vehicle->fresh()->published_at);
        $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_price_changes_are_recorded_in_the_history(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'price' => '24000.00']);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/price';

        $this->actingAs($actor)->patchJson($url, ['price' => 23000, 'reason' => 'Market adjustment'])
            ->assertOk()
            ->assertJsonPath('data.price', '23000.00');

        $this->assertDatabaseHas('vehicle_price_history', [
            'vehicle_id' => $vehicle->id,
            'previous_price' => '24000.00',
            'new_price' => '23000.00',
            'reason' => 'Market adjustment',
            'changed_by_user_id' => $actor->id,
        ]);

        $this->actingAs($actor)->patchJson($url, ['price' => 23000])->assertOk();
        $this->assertDatabaseCount('vehicle_price_history', 1);

        $this->actingAs($actor)->getJson('/api/v1/admin/vehicles/'.$vehicle->id.'/price-history')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.new_price', '23000.00');
    }

    public function test_consecutive_price_changes_chain_the_history(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'price' => '24000.00']);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/price';

        $this->actingAs($actor)->patchJson($url, ['price' => 23000])->assertOk();
        $this->actingAs($actor)->patchJson($url, ['price' => 22000])->assertOk();

        $this->assertSame('22000.00', $vehicle->fresh()->price);
        $this->assertDatabaseCount('vehicle_price_history', 2);

        $history = $vehicle->priceHistory()->orderBy('created_at')->orderBy('id')->get();
        $this->assertSame('23000.00', $history[1]->previous_price);
        $this->assertSame('22000.00', $history[1]->new_price);
    }

    public function test_a_seller_cannot_access_the_vehicles_of_another_seller(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $other->id]);
        $actor = $seller->user->fresh();
        $base = '/api/v1/admin/vehicles/'.$vehicle->id;

        $this->actingAs($actor)->getJson($base)->assertNotFound();
        $this->actingAs($actor)->patchJson($base, ['exterior_color' => 'black'])->assertNotFound();
        $this->actingAs($actor)->deleteJson($base)->assertNotFound();
        $this->actingAs($actor)->patchJson($base.'/price', ['price' => 1])->assertNotFound();
        $this->actingAs($actor)->patchJson($base.'/status', ['status' => 'reserved'])->assertNotFound();
        $this->actingAs($actor)->patchJson($base.'/publish', ['is_published' => true])->assertNotFound();
        $this->actingAs($actor)->getJson($base.'/price-history')->assertNotFound();
        $this->actingAs($actor)->getJson('/api/v1/admin/vehicles')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_vehicle_with_a_sale_cannot_be_deleted(): void
    {
        $sale = Sale::factory()->create();
        $vehicle = $sale->vehicle;

        $this->actingAs($vehicle->seller->user->fresh())
            ->deleteJson('/api/v1/admin/vehicles/'.$vehicle->id)
            ->assertStatus(409);

        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'deleted_at' => null]);
    }

    public function test_the_inventory_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/vehicles')->assertUnauthorized();
        $this->postJson('/api/v1/admin/vehicles', $this->payload())->assertUnauthorized();
    }
}
