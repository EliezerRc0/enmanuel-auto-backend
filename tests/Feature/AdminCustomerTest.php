<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_seller_only_sees_the_customers_of_their_own_business(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $own = Customer::factory()->create();
        Lead::factory()->create(['customer_id' => $own->id, 'seller_id' => $seller->id]);
        $foreign = Customer::factory()->create();
        Lead::factory()->create(['customer_id' => $foreign->id, 'seller_id' => $other->id]);
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->getJson('/api/v1/admin/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);

        $this->actingAs($actor)->getJson('/api/v1/admin/customers/'.$own->id)->assertOk();
        $this->actingAs($actor)->getJson('/api/v1/admin/customers/'.$foreign->id)->assertNotFound();
        $this->actingAs($actor)->patchJson('/api/v1/admin/customers/'.$foreign->id, ['first_name' => 'X'])->assertNotFound();
    }

    public function test_a_customer_update_normalizes_the_contact_and_records_the_consent(): void
    {
        $seller = Seller::factory()->create();
        $customer = Customer::factory()->create(['email' => 'ana@example.test', 'phone' => null]);
        Lead::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/customers/'.$customer->id;

        $this->actingAs($actor)->patchJson($url, ['phone' => '(305) 555-0134', 'marketing_consent' => true])
            ->assertOk();

        $customer->refresh();
        $this->assertSame('+13055550134', $customer->phone);
        $this->assertTrue($customer->marketing_consent);
        $this->assertNotNull($customer->consent_at);

        $this->actingAs($actor)->patchJson($url, ['marketing_consent' => false])->assertOk();

        $customer->refresh();
        $this->assertFalse($customer->marketing_consent);
        $this->assertNull($customer->consent_at);
    }

    public function test_a_customer_cannot_be_left_without_a_contact_method(): void
    {
        $seller = Seller::factory()->create();
        $customer = Customer::factory()->create(['email' => 'ana@example.test', 'phone' => '+13055550134']);
        Lead::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id]);

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/customers/'.$customer->id, ['email' => null, 'phone' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'phone']);
    }

    public function test_a_customer_cannot_take_the_contact_of_another_customer(): void
    {
        $seller = Seller::factory()->create();
        $customer = Customer::factory()->create(['email' => 'ana@example.test', 'phone' => null]);
        Lead::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id]);
        Customer::factory()->create(['email' => 'other@example.test', 'phone' => '+13055550199']);

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/customers/'.$customer->id, ['email' => 'other@example.test'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_customer_administration_requires_authentication(): void
    {
        $customer = Customer::factory()->create();

        $this->getJson('/api/v1/admin/customers')->assertUnauthorized();
        $this->getJson('/api/v1/admin/customers/'.$customer->id)->assertUnauthorized();
    }
}
