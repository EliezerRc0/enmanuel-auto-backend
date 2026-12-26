<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\CommissionStatus;
use App\Enums\LeadStatus;
use App\Enums\VehicleStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSaleTest extends TestCase
{
    use RefreshDatabase;

    private function admin(Dealership $dealership): User
    {
        return User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'admin'])->id,
            'dealership_id' => $dealership->id,
        ])->fresh();
    }

    /**
     * A customer that already contacted the seller.
     */
    private function customerOf(Seller $seller): Customer
    {
        $customer = Customer::factory()->create();
        Lead::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id]);

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Vehicle $vehicle, Customer $customer, array $overrides = []): array
    {
        return array_merge([
            'vehicle_id' => $vehicle->id,
            'customer_id' => $customer->id,
            'final_sale_price' => 23000,
            'payment_type' => 'cash',
        ], $overrides);
    }

    public function test_a_seller_registers_the_sale_of_their_own_vehicle(): void
    {
        $dealership = Dealership::factory()->create();
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $vehicle = Vehicle::factory()->create([
            'seller_id' => $seller->id, 'status' => 'available',
            'is_published' => true, 'published_at' => now(),
        ]);
        $customer = $this->customerOf($seller);
        $lead = Lead::factory()->create([
            'customer_id' => $customer->id, 'seller_id' => $seller->id, 'status' => 'negotiation',
        ]);

        $response = $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer, ['lead_id' => $lead->id]))
            ->assertCreated();

        $sale = Sale::findOrFail($response->json('data.id'));
        $vehicle->refresh();

        $this->assertSame($seller->id, $sale->seller_id);
        $this->assertSame(CommissionStatus::Pending, $sale->commission_status);
        $this->assertSame(VehicleStatus::Sold, $vehicle->status);
        $this->assertFalse($vehicle->is_published);
        $this->assertSame(LeadStatus::Won, $lead->fresh()->status);
    }

    public function test_the_sale_wins_the_lead_from_any_open_status(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $lead = Lead::factory()->create([
            'seller_id' => $seller->id, 'status' => 'contacted', 'next_follow_up_at' => now()->addDay(),
        ]);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $lead->customer, ['lead_id' => $lead->id]))
            ->assertCreated();

        $this->assertSame(LeadStatus::Won, $lead->fresh()->status);
        $this->assertNull($lead->fresh()->next_follow_up_at);
    }

    public function test_a_sale_cannot_reference_a_customer_outside_the_scope(): void
    {
        $dealership = Dealership::factory()->create();
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $foreign = $this->customerOf(Seller::factory()->create());
        $missing = '00000000-0000-4000-8000-000000000000';

        foreach ([$seller->user->fresh(), $this->admin($dealership)] as $actor) {
            $rejected = $this->actingAs($actor)
                ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $foreign))
                ->assertStatus(422)
                ->assertJsonValidationErrors('customer_id');
            $unknown = $this->actingAs($actor)
                ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $foreign, ['customer_id' => $missing]))
                ->assertStatus(422);

            $this->assertSame($unknown->json('errors'), $rejected->json('errors'));
            $this->actingAs($actor)->getJson('/api/v1/admin/customers/'.$foreign->id)->assertNotFound();
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(VehicleStatus::Available, $vehicle->fresh()->status);
    }

    public function test_a_vehicle_cannot_be_sold_twice(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $customer = $this->customerOf($seller);
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer))->assertCreated();

        $this->actingAs($actor)->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer))
            ->assertStatus(422)
            ->assertJsonValidationErrors('vehicle_id');

        $this->assertDatabaseCount('sales', 1);
    }

    public function test_a_vehicle_that_is_not_available_cannot_be_sold(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'draft']);
        $customer = $this->customerOf($seller);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer))
            ->assertStatus(422)
            ->assertJsonValidationErrors('vehicle_id');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(VehicleStatus::Draft, $vehicle->fresh()->status);
    }

    public function test_a_seller_cannot_sell_the_vehicle_of_another_seller(): void
    {
        $seller = Seller::factory()->create();
        $foreign = Vehicle::factory()->create(['status' => 'available']);
        $customer = $this->customerOf($seller);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($foreign, $customer))
            ->assertNotFound();

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_a_lead_of_another_customer_rolls_the_sale_back(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $customer = $this->customerOf($seller);
        $foreignLead = Lead::factory()->create(['seller_id' => $seller->id, 'status' => 'negotiation']);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer, ['lead_id' => $foreignLead->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('lead_id');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(VehicleStatus::Available, $vehicle->fresh()->status);
    }

    public function test_a_seller_cannot_set_the_profitability_or_the_commission(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $customer = $this->customerOf($seller);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer, [
                'front_end_gross' => 1000,
                'commission_amount' => 500,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['front_end_gross', 'commission_amount']);
    }

    public function test_the_future_appointments_of_the_sold_vehicle_are_resolved_by_type(): void
    {
        $dealership = Dealership::factory()->create();
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $customer = $this->customerOf($seller);

        $testDrive = Appointment::factory()->create([
            'seller_id' => $seller->id, 'dealership_id' => $dealership->id,
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'appointment_type' => 'test_drive', 'status' => 'confirmed',
            'start_at' => now()->addDays(2)->startOfHour(),
            'end_at' => now()->addDays(2)->startOfHour()->addHour(),
        ]);
        $consultation = Appointment::factory()->create([
            'seller_id' => $seller->id, 'dealership_id' => $dealership->id,
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'appointment_type' => 'financing_consultation', 'status' => 'pending',
            'start_at' => now()->addDays(3)->startOfHour(),
            'end_at' => now()->addDays(3)->startOfHour()->addHour(),
        ]);
        $unrelated = Appointment::factory()->create([
            'seller_id' => $seller->id, 'dealership_id' => $dealership->id,
            'customer_id' => $customer->id,
            'appointment_type' => 'vehicle_viewing', 'status' => 'pending',
            'start_at' => now()->addDays(4)->startOfHour(),
            'end_at' => now()->addDays(4)->startOfHour()->addHour(),
        ]);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer))
            ->assertCreated();

        $testDrive->refresh();
        $this->assertSame(AppointmentStatus::Cancelled, $testDrive->status);
        $this->assertSame('vehicle_sold', $testDrive->cancellation_reason);
        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $testDrive->id,
            'previous_status' => 'confirmed',
            'new_status' => 'cancelled',
        ]);

        $this->assertSame(AppointmentStatus::Pending, $consultation->fresh()->status);
        $this->assertSame(AppointmentStatus::Pending, $unrelated->fresh()->status);
    }

    public function test_only_the_administration_sees_the_profitability_and_can_change_the_commission(): void
    {
        $dealership = Dealership::factory()->create();
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $admin = $this->admin($dealership);
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $customer = $this->customerOf($seller);

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/sales', $this->payload($vehicle, $customer, [
            'front_end_gross' => 1000,
            'back_end_gross' => 800,
            'commission_amount' => 500,
            'notes' => 'Internal note',
        ]))->assertCreated();

        $sale = Sale::findOrFail($response->json('data.id'));

        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/sales/'.$sale->id)
            ->assertOk()
            ->assertJsonPath('data.commission_amount', '500.00')
            ->assertJsonMissingPath('data.front_end_gross')
            ->assertJsonMissingPath('data.back_end_gross')
            ->assertJsonMissingPath('data.notes');

        $this->actingAs($admin)->getJson('/api/v1/admin/sales/'.$sale->id)
            ->assertOk()
            ->assertJsonPath('data.front_end_gross', '1000.00')
            ->assertJsonPath('data.notes', 'Internal note');

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/sales/'.$sale->id.'/commission', ['commission_status' => 'approved'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/sales/'.$sale->id.'/commission', ['commission_status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.commission_status', 'approved');

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/sales/'.$sale->id.'/commission', ['commission_status' => 'paid'])
            ->assertOk();

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/sales/'.$sale->id.'/commission', ['commission_status' => 'pending'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('commission_status');
    }

    public function test_a_seller_only_sees_their_own_sales(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();

        $ownVehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'sold']);
        $own = Sale::factory()->create(['vehicle_id' => $ownVehicle->id, 'seller_id' => $seller->id]);

        $foreignVehicle = Vehicle::factory()->create(['seller_id' => $other->id, 'status' => 'sold']);
        $foreign = Sale::factory()->create(['vehicle_id' => $foreignVehicle->id, 'seller_id' => $other->id]);

        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/sales/'.$foreign->id)->assertNotFound();
        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/sales')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
    }

    public function test_sales_require_authentication(): void
    {
        $this->getJson('/api/v1/admin/sales')->assertUnauthorized();
        $this->postJson('/api/v1/admin/sales', [])->assertUnauthorized();
    }
}
