<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Seller;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicLeadTest extends TestCase
{
    public function test_a_visitor_can_contact_a_seller_using_the_public_slug(): void
    {
        $seller = Seller::factory()->create();
        $payload = $this->payload($seller, ['seller_slug' => $seller->slug]);
        unset($payload['seller_id']);

        $this->postJson('/api/v1/leads', $payload)->assertCreated();
        $this->assertDatabaseHas('leads', ['seller_id' => $seller->id]);

        $payload['seller_slug'] = 'unknown-seller';
        $this->postJson('/api/v1/leads', $payload)->assertUnprocessable()->assertJsonValidationErrors('seller_id');
    }

    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Seller $seller, array $overrides = []): array
    {
        return array_merge([
            'seller_id' => $seller->id,
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => 'Ana.Perez@Example.test',
            'phone' => '(305) 555-0134',
            'message' => 'I am interested in the sedan.',
        ], $overrides);
    }

    public function test_a_visitor_creates_a_lead_without_an_account(): void
    {
        $seller = Seller::factory()->create();

        $response = $this->postJson('/api/v1/leads', $this->payload($seller))->assertCreated();

        $lead = Lead::findOrFail($response->json('data.id'));
        $customer = $lead->customer;

        $this->assertSame('ana.perez@example.test', $customer->email);
        $this->assertSame('+13055550134', $customer->phone);
        $this->assertFalse($customer->marketing_consent);
        $this->assertNull($customer->consent_at);
        $this->assertSame($seller->id, $lead->seller_id);
        $this->assertSame(LeadStatus::New, $lead->status);
        $this->assertSame(LeadSource::Website, $lead->source);
        $this->assertNull($lead->notes);
    }

    public function test_the_public_response_does_not_expose_private_data(): void
    {
        $seller = Seller::factory()->create();

        $this->postJson('/api/v1/leads', $this->payload($seller, [
            'notes' => 'Internal note that must be ignored',
            'estimated_budget' => 30000,
        ]))
            ->assertCreated()
            ->assertJsonMissingPath('data.notes')
            ->assertJsonMissingPath('data.customer_id')
            ->assertJsonMissingPath('data.customer')
            ->assertJsonMissingPath('data.seller_id');

        $this->assertNull(Lead::firstOrFail()->notes);
    }

    public function test_at_least_one_contact_method_is_required(): void
    {
        $seller = Seller::factory()->create();

        $this->postJson('/api/v1/leads', $this->payload($seller, ['email' => null, 'phone' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'phone']);

        $this->postJson('/api/v1/leads', $this->payload($seller, ['phone' => '12345']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_an_existing_customer_is_reused_by_email_or_phone(): void
    {
        $seller = Seller::factory()->create();
        $customer = Customer::factory()->create(['email' => 'ana@example.test', 'phone' => null]);

        $this->postJson('/api/v1/leads', $this->payload($seller, [
            'email' => 'ANA@example.test', 'phone' => '(305) 555-0134',
        ]))->assertCreated();

        $this->assertDatabaseCount('customers', 1);
        $this->assertSame('+13055550134', $customer->fresh()->phone);

        $this->postJson('/api/v1/leads', $this->payload($seller, [
            'email' => 'another@example.test', 'phone' => '3055550134',
        ]))->assertCreated();

        $this->assertDatabaseCount('customers', 1);
        $this->assertSame('ana@example.test', $customer->fresh()->email);
        $this->assertDatabaseCount('leads', 2);
    }

    public function test_an_ambiguous_identity_is_rejected_without_merging(): void
    {
        $seller = Seller::factory()->create();
        Customer::factory()->create(['email' => 'ana@example.test', 'phone' => null]);
        Customer::factory()->create(['email' => 'other@example.test', 'phone' => '+13055550134']);

        $this->postJson('/api/v1/leads', $this->payload($seller, [
            'email' => 'ana@example.test', 'phone' => '3055550134',
        ]))->assertStatus(409);

        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_marketing_consent_must_be_explicit(): void
    {
        $seller = Seller::factory()->create();

        $this->postJson('/api/v1/leads', $this->payload($seller, ['marketing_consent' => true]))->assertCreated();

        $customer = Customer::firstOrFail();
        $this->assertTrue($customer->marketing_consent);
        $this->assertNotNull($customer->consent_at);
    }

    public function test_the_seller_must_be_public_and_the_vehicle_published(): void
    {
        $seller = Seller::factory()->create();
        $inactive = Seller::factory()->create(['is_active' => false]);
        $draft = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $foreign = Vehicle::factory()->create(['is_published' => true, 'published_at' => now(), 'status' => 'available']);
        $published = Vehicle::factory()->create([
            'seller_id' => $seller->id, 'is_published' => true, 'published_at' => now(), 'status' => 'available',
        ]);

        $this->postJson('/api/v1/leads', $this->payload($inactive))
            ->assertStatus(422)->assertJsonValidationErrors('seller_id');
        $this->postJson('/api/v1/leads', $this->payload($seller, ['vehicle_id' => $draft->id]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->postJson('/api/v1/leads', $this->payload($seller, ['vehicle_id' => $foreign->id]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');

        $this->postJson('/api/v1/leads', $this->payload($seller, ['vehicle_id' => $published->id]))
            ->assertCreated();

        $this->assertSame($published->id, Lead::firstOrFail()->vehicle_id);
    }

    public function test_lead_submissions_are_rate_limited(): void
    {
        $seller = Seller::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/leads', $this->payload($seller, ['email' => "visitor{$attempt}@example.test"]))
                ->assertCreated();
        }

        $this->postJson('/api/v1/leads', $this->payload($seller, ['email' => 'visitor5@example.test']))
            ->assertTooManyRequests();
    }
}
