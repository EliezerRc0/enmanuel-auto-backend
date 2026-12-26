<?php

namespace Tests\Feature;

use App\Enums\LeadStatus;
use App\Enums\VehicleStatus;
use App\Models\Appointment;
use App\Models\Lead;
use App\Models\Sale;
use App\Models\Vehicle;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demonstration_data_is_consistent_and_can_be_loaded_twice(): void
    {
        config(['demo.password' => 'test-only-password']);
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('vehicles', 2);
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('sales', 1);
        $sale = Sale::firstOrFail();
        $appointment = Appointment::firstOrFail();
        $this->assertSame(VehicleStatus::Sold, $sale->vehicle->status);
        $this->assertSame(LeadStatus::Won, $sale->lead->status);
        $this->assertSame($appointment->seller_id, $appointment->vehicle->seller_id);
        $this->assertSame($appointment->customer_id, $appointment->lead->customer_id);
    }

    public function test_demonstration_seeder_requires_a_configured_password(): void
    {
        config(['demo.password' => null]);

        $this->expectException(RuntimeException::class);
        $this->seed(DemoSeeder::class);
    }

    public function test_demonstration_seeder_cannot_run_in_production(): void
    {
        $previousEnvironment = app()->environment();
        app()->instance('env', 'production');

        try {
            $this->expectException(RuntimeException::class);
            app(DemoSeeder::class)->run();
        } finally {
            app()->instance('env', $previousEnvironment);
        }
    }

    public function test_factories_create_consistent_related_records(): void
    {
        $vehicle = Vehicle::factory()->create();
        $lead = Lead::factory()->create();
        $appointment = Appointment::factory()->create();
        $sale = Sale::factory()->create();

        $this->assertSame($vehicle->seller->dealership_id, $vehicle->dealership_id);
        $this->assertNotNull($lead->customer);
        $this->assertSame($appointment->seller->dealership_id, $appointment->dealership_id);
        $this->assertSame($sale->vehicle->seller_id, $sale->seller_id);
        $this->assertSame(VehicleStatus::Sold, $sale->vehicle->status);
    }
}
