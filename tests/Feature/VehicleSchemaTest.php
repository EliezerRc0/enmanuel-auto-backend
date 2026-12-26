<?php

namespace Tests\Feature;

use App\Enums\VehicleCondition;
use App\Enums\VehicleStatus;
use App\Models\Brand;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VehicleSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function vehicleAttributes(): array
    {
        $user = User::factory()->create();
        $dealership = Dealership::create(['name' => 'Example Motors']);
        $seller = Seller::create(['user_id' => $user->id, 'dealership_id' => $dealership->id, 'display_name' => 'Ana', 'slug' => 'ana']);
        $brand = Brand::create(['name' => 'Toyota']);
        $model = $brand->models()->create(['name' => 'Camry']);

        return [
            'seller_id' => $seller->id, 'dealership_id' => $dealership->id,
            'vehicle_model_id' => $model->id, 'vin' => '1HGCM82633A004352',
            'stock_number' => 'A1', 'year' => 2023, 'price' => '24000.00',
            'mileage' => 12000, 'condition' => 'used', 'body_type' => 'sedan',
            'exterior_color' => 'white', 'transmission' => 'automatic',
            'fuel_type' => 'gasoline', 'drivetrain' => 'fwd', 'slug' => 'example-car',
        ];
    }

    public function test_vehicle_can_have_only_one_primary_image(): void
    {
        $vehicle = Vehicle::create($this->vehicleAttributes());
        $vehicle->images()->create(['image_url' => 'one', 'storage_key' => 'one', 'is_primary' => true]);

        $this->expectException(QueryException::class);
        $vehicle->images()->create(['image_url' => 'two', 'storage_key' => 'two', 'is_primary' => true]);
    }

    public function test_vehicle_domain_values_are_cast_to_enums(): void
    {
        $vehicle = Vehicle::create($this->vehicleAttributes())->fresh();

        $this->assertSame(VehicleCondition::Used, $vehicle->condition);
        $this->assertSame(VehicleStatus::Draft, $vehicle->status);
    }

    public function test_vehicle_trim_must_belong_to_selected_model(): void
    {
        $attributes = $this->vehicleAttributes();
        $otherModel = Brand::create(['name' => 'Honda'])->models()->create(['name' => 'Accord']);
        $trim = $otherModel->trims()->create(['name' => 'EX']);
        $attributes['vehicle_trim_id'] = $trim->id;

        $this->expectException(QueryException::class);
        Vehicle::create($attributes);
    }

    public function test_vehicle_seller_must_belong_to_selected_dealership(): void
    {
        $attributes = $this->vehicleAttributes();
        $attributes['dealership_id'] = Dealership::create(['name' => 'Other dealership'])->id;

        $this->expectException(QueryException::class);
        Vehicle::create($attributes);
    }

    public function test_postgresql_rejects_negative_prices(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This constraint is implemented in PostgreSQL.');
        }

        $attributes = $this->vehicleAttributes();
        $attributes['price'] = '-1.00';
        $this->expectException(QueryException::class);
        Vehicle::create($attributes);
    }

    public function test_duplicate_vin_is_rejected(): void
    {
        $attributes = $this->vehicleAttributes();
        Vehicle::create($attributes);
        $attributes['slug'] = 'another-car';
        $attributes['stock_number'] = 'A2';

        $this->expectException(QueryException::class);
        Vehicle::create($attributes);
    }

    public function test_stock_number_is_unique_per_dealership(): void
    {
        $attributes = $this->vehicleAttributes();
        Vehicle::create($attributes);
        $attributes['slug'] = 'another-car';
        $attributes['vin'] = '1HGCM82633A004353';

        $this->expectException(QueryException::class);
        Vehicle::create($attributes);
    }

    public function test_price_history_keeps_a_reference_to_the_user_and_vehicle(): void
    {
        $vehicle = Vehicle::create($this->vehicleAttributes());
        $history = $vehicle->priceHistory()->create([
            'previous_price' => '24000.00', 'new_price' => '23000.00',
            'changed_by_user_id' => $vehicle->seller->user_id,
        ]);

        $this->assertTrue($history->changedBy->is($vehicle->seller->user));
        $this->assertTrue($history->vehicle->is($vehicle));
        $this->assertSame('23000.00', $history->new_price);
    }
}
