<?php

namespace Tests\Feature;

use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_seller_only_sees_and_updates_their_own_leads(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $lead = Lead::factory()->create(['seller_id' => $seller->id]);
        $foreign = Lead::factory()->create(['seller_id' => $other->id]);
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->getJson('/api/v1/admin/leads')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lead->id);

        $this->actingAs($actor)->getJson('/api/v1/admin/leads/'.$lead->id)->assertOk();
        $this->actingAs($actor)->getJson('/api/v1/admin/leads/'.$foreign->id)->assertNotFound();
        $this->actingAs($actor)->patchJson('/api/v1/admin/leads/'.$foreign->id, ['notes' => 'x'])->assertNotFound();
        $this->actingAs($actor)->patchJson('/api/v1/admin/leads/'.$foreign->id.'/status', ['status' => 'contacted'])->assertNotFound();
    }

    public function test_an_admin_sees_the_leads_of_their_dealership_only(): void
    {
        $dealership = Dealership::factory()->create();
        $admin = User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'admin'])->id,
            'dealership_id' => $dealership->id,
        ])->fresh();
        $own = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $foreign = Seller::factory()->create();
        Lead::factory()->create(['seller_id' => $own->id]);
        Lead::factory()->create(['seller_id' => $foreign->id]);

        $this->actingAs($admin)->getJson('/api/v1/admin/leads')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_lead_response_carries_the_internal_notes(): void
    {
        $seller = Seller::factory()->create();
        $lead = Lead::factory()->create(['seller_id' => $seller->id, 'notes' => 'Called twice']);

        $this->actingAs($seller->user->fresh())
            ->getJson('/api/v1/admin/leads/'.$lead->id)
            ->assertOk()
            ->assertJsonPath('data.notes', 'Called twice')
            ->assertJsonPath('data.customer.email', $lead->customer->email);
    }

    public function test_lead_status_transitions_are_validated(): void
    {
        $seller = Seller::factory()->create();
        $lead = Lead::factory()->create([
            'seller_id' => $seller->id,
            'status' => 'new',
            'next_follow_up_at' => now()->addDay(),
        ]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/leads/'.$lead->id.'/status';

        $this->actingAs($actor)->patchJson($url, ['status' => 'won'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($actor)->patchJson($url, ['status' => 'negotiation'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($actor)->patchJson($url, ['status' => 'not_a_status'])
            ->assertStatus(422)->assertJsonValidationErrors('status');

        $this->actingAs($actor)->patchJson($url, ['status' => 'contacted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'contacted');
        $this->assertNotNull($lead->fresh()->last_contact_at);

        $this->actingAs($actor)->patchJson($url, ['status' => 'lost'])->assertOk();
        $this->assertNull($lead->fresh()->next_follow_up_at);

        $this->actingAs($actor)->patchJson($url, ['status' => 'contacted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'contacted');
    }

    public function test_the_lead_update_does_not_accept_status_or_ownership(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $lead = Lead::factory()->create(['seller_id' => $seller->id]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/leads/'.$lead->id;

        $this->actingAs($actor)->patchJson($url, ['status' => 'contacted'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($actor)->patchJson($url, ['seller_id' => $other->id])
            ->assertStatus(422)->assertJsonValidationErrors('seller_id');

        $this->actingAs($actor)->patchJson($url, [
            'notes' => 'Called twice',
            'next_follow_up_at' => '2026-12-20 10:00:00',
        ])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Called twice');

        $this->assertSame('new', $lead->fresh()->status->value);
    }

    public function test_a_lead_can_only_reference_a_vehicle_of_its_seller(): void
    {
        $seller = Seller::factory()->create();
        $foreign = Vehicle::factory()->create();
        $own = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $lead = Lead::factory()->create(['seller_id' => $seller->id]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/leads/'.$lead->id;

        $this->actingAs($actor)->patchJson($url, ['vehicle_id' => $foreign->id])
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');

        $this->actingAs($actor)->patchJson($url, ['vehicle_id' => $own->id])->assertOk();
        $this->assertSame($own->id, $lead->fresh()->vehicle_id);
    }

    public function test_lead_administration_requires_authentication(): void
    {
        $lead = Lead::factory()->create();

        $this->getJson('/api/v1/admin/leads')->assertUnauthorized();
        $this->getJson('/api/v1/admin/leads/'.$lead->id)->assertUnauthorized();
        $this->patchJson('/api/v1/admin/leads/'.$lead->id.'/status', ['status' => 'contacted'])->assertUnauthorized();
    }
}
