<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeadSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function seller(string $slug): Seller
    {
        $user = User::factory()->create();
        $dealership = Dealership::create(['name' => 'Example Motors']);

        return Seller::create(['user_id' => $user->id, 'dealership_id' => $dealership->id, 'display_name' => $slug, 'slug' => $slug]);
    }

    public function test_lead_keeps_its_customer_and_seller_and_is_soft_deleted(): void
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test']);
        $seller = $this->seller('seller-one');
        $lead = Lead::create(['customer_id' => $customer->id, 'seller_id' => $seller->id, 'source' => 'website']);

        $this->assertTrue($lead->customer->is($customer));
        $this->assertTrue($lead->seller->is($seller));
        $lead->delete();
        $this->assertSoftDeleted($lead);
    }

    public function test_lead_vehicle_must_belong_to_the_same_seller(): void
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test']);
        $seller = $this->seller('seller-one');
        $otherSeller = $this->seller('seller-two');
        $model = Brand::create(['name' => 'Toyota'])->models()->create(['name' => 'Camry']);
        $vehicle = Vehicle::create([
            'seller_id' => $otherSeller->id, 'dealership_id' => $otherSeller->dealership_id,
            'vehicle_model_id' => $model->id, 'vin' => '1HGCM82633A004352',
            'stock_number' => 'A1', 'year' => 2023, 'price' => '24000.00', 'mileage' => 12000,
            'condition' => 'used', 'body_type' => 'sedan', 'exterior_color' => 'white',
            'transmission' => 'automatic', 'fuel_type' => 'gasoline', 'drivetrain' => 'fwd', 'slug' => 'example-car',
        ]);

        $this->expectException(QueryException::class);
        Lead::create(['customer_id' => $customer->id, 'seller_id' => $seller->id, 'vehicle_id' => $vehicle->id, 'source' => 'website']);
    }

    public function test_postgresql_rejects_negative_budget(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This constraint is implemented in PostgreSQL.');
        }

        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test']);
        $seller = $this->seller('seller-one');
        $this->expectException(QueryException::class);
        Lead::create(['customer_id' => $customer->id, 'seller_id' => $seller->id, 'source' => 'website', 'estimated_budget' => '-1']);
    }

    public function test_customer_with_leads_cannot_be_physically_deleted(): void
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test']);
        $seller = $this->seller('seller-one');
        Lead::create(['customer_id' => $customer->id, 'seller_id' => $seller->id, 'source' => 'website']);

        $this->expectException(QueryException::class);
        $customer->forceDelete();
    }
}
