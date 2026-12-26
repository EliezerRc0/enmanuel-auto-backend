<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Seller;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_answers_with_zeroed_metrics_when_there_is_no_data(): void
    {
        $seller = Seller::factory()->create();
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->getJson('/api/v1/admin/dashboard/overview')
            ->assertOk()
            ->assertJsonPath('data.vehicles.available', 0)
            ->assertJsonPath('data.vehicles.published', 0)
            ->assertJsonPath('data.vehicles.reserved', 0)
            ->assertJsonPath('data.vehicles.sold', 0)
            ->assertJsonPath('data.customers', 0)
            ->assertJsonPath('data.leads.new', 0)
            ->assertJsonPath('data.leads.pending_contact', 0)
            ->assertJsonPath('data.appointments.pending', 0)
            ->assertJsonPath('data.sales.total', 0)
            ->assertJsonPath('data.commissions.pending', '0');

        $this->actingAs($actor)->getJson('/api/v1/admin/dashboard/leads')
            ->assertOk()
            ->assertJsonPath('data.conversion', null)
            ->assertJsonCount(0, 'data.by_source');

        $this->actingAs($actor)->getJson('/api/v1/admin/dashboard/appointments')
            ->assertOk()
            ->assertJsonPath('data.conversion_to_sales', null);
    }

    public function test_the_metrics_count_the_records_of_the_scope(): void
    {
        $seller = Seller::factory()->create();
        $customer = Customer::factory()->create();

        Vehicle::factory()->count(2)->create(['seller_id' => $seller->id, 'status' => 'available']);
        Vehicle::factory()->create([
            'seller_id' => $seller->id, 'status' => 'available',
            'is_published' => true, 'published_at' => now(),
        ]);
        Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'sold']);

        Lead::factory()->create([
            'seller_id' => $seller->id, 'customer_id' => $customer->id,
            'status' => 'new', 'source' => 'website',
        ]);
        Lead::factory()->create([
            'seller_id' => $seller->id, 'customer_id' => $customer->id,
            'status' => 'won', 'source' => 'instagram', 'last_contact_at' => now(),
        ]);

        $actor = $seller->user->fresh();

        $this->actingAs($actor)->getJson('/api/v1/admin/dashboard/overview')
            ->assertOk()
            ->assertJsonPath('data.vehicles.available', 3)
            ->assertJsonPath('data.vehicles.published', 1)
            ->assertJsonPath('data.vehicles.sold', 1)
            ->assertJsonPath('data.leads.new', 1)
            ->assertJsonPath('data.leads.total', 2)
            ->assertJsonPath('data.leads.pending_contact', 1);

        $this->actingAs($actor)->getJson('/api/v1/admin/dashboard/leads')
            ->assertOk()
            ->assertJsonPath('data.conversion', 0.5)
            ->assertJsonCount(2, 'data.by_source');
    }

    public function test_a_seller_only_sees_their_own_metrics(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();

        Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        Vehicle::factory()->count(3)->create(['seller_id' => $other->id, 'status' => 'available']);

        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/dashboard/overview')
            ->assertOk()
            ->assertJsonPath('data.vehicles.available', 1);
    }

    public function test_the_range_filters_the_metrics(): void
    {
        $seller = Seller::factory()->create();
        $customer = Customer::factory()->create();
        $old = Lead::factory()->create([
            'seller_id' => $seller->id, 'customer_id' => $customer->id, 'status' => 'new',
        ]);
        DB::table('leads')->where('id', $old->id)->update(['created_at' => now()->subDays(60)]);
        Lead::factory()->create([
            'seller_id' => $seller->id, 'customer_id' => $customer->id, 'status' => 'new',
        ]);

        $this->actingAs($seller->user->fresh())
            ->getJson('/api/v1/admin/dashboard/leads?from='.now()->subDays(7)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.counts.total', 1);

        $this->actingAs($seller->user->fresh())
            ->getJson('/api/v1/admin/dashboard/leads?from='.now()->subDays(90)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.counts.total', 2);
    }

    public function test_an_invalid_range_is_rejected(): void
    {
        $seller = Seller::factory()->create();

        $this->actingAs($seller->user->fresh())
            ->getJson('/api/v1/admin/dashboard/overview?from=2026-12-10&to=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    public function test_the_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/dashboard/overview')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/sales')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/leads')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/appointments')->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard/commissions')->assertUnauthorized();
    }
}
