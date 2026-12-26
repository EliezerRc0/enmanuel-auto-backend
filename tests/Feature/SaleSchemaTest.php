<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function saleAttributes(): array
    {
        $seller = Seller::create([
            'user_id' => User::factory()->create()->id,
            'dealership_id' => Dealership::create(['name' => 'Example Motors'])->id,
            'display_name' => 'Ana', 'slug' => 'ana',
        ]);
        $customer = Customer::create(['first_name' => 'Luis', 'last_name' => 'Perez', 'email' => 'luis@example.test']);
        $model = Brand::create(['name' => 'Toyota'])->models()->create(['name' => 'Camry']);
        $vehicle = Vehicle::create([
            'seller_id' => $seller->id, 'dealership_id' => $seller->dealership_id, 'vehicle_model_id' => $model->id,
            'vin' => '1HGCM82633A004352', 'stock_number' => 'A1', 'year' => 2023, 'price' => '24000.00',
            'mileage' => 12000, 'condition' => 'used', 'body_type' => 'sedan', 'exterior_color' => 'white',
            'transmission' => 'automatic', 'fuel_type' => 'gasoline', 'drivetrain' => 'fwd', 'slug' => 'example-car',
        ]);

        return [
            'vehicle_id' => $vehicle->id, 'customer_id' => $customer->id, 'seller_id' => $seller->id,
            'final_sale_price' => '23000.00', 'payment_type' => 'cash', 'sold_at' => '2030-01-01 10:00:00+00',
        ];
    }

    public function test_a_vehicle_can_only_be_sold_once(): void
    {
        $attributes = $this->saleAttributes();
        Sale::create($attributes);

        $this->expectException(QueryException::class);
        Sale::create($attributes);
    }

    public function test_sale_seller_must_match_vehicle_seller(): void
    {
        $attributes = $this->saleAttributes();
        $otherSeller = Seller::create([
            'user_id' => User::factory()->create()->id,
            'dealership_id' => Dealership::create(['name' => 'Another dealer'])->id,
            'display_name' => 'Pedro', 'slug' => 'pedro',
        ]);
        $attributes['seller_id'] = $otherSeller->id;

        $this->expectException(QueryException::class);
        Sale::create($attributes);
    }

    public function test_postgresql_rejects_negative_sale_price(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This constraint is implemented in PostgreSQL.');
        }

        $attributes = $this->saleAttributes();
        $attributes['final_sale_price'] = '-1';

        $this->expectException(QueryException::class);
        Sale::create($attributes);
    }
}
