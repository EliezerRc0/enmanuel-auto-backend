<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollaboratorPortalTest extends TestCase
{
    use RefreshDatabase;

    private function userAt(Dealership $dealership, UserRole $role): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => $role->value])->id, 'dealership_id' => $dealership->id, 'is_active' => true]);
    }

    private function publishedVehicle(Dealership $dealership): Vehicle
    {
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);

        return Vehicle::factory()->create([
            'seller_id' => $seller->id, 'dealership_id' => $dealership->id, 'status' => 'available',
            'is_published' => true, 'published_at' => now(),
        ]);
    }

    public function test_a_referral_is_attributed_to_the_authenticated_collaborator_and_is_private(): void
    {
        $dealership = Dealership::factory()->create();
        $collaborator = $this->userAt($dealership, UserRole::Collaborator);
        $other = $this->userAt($dealership, UserRole::Collaborator);
        $vehicle = $this->publishedVehicle($dealership);
        $outside = $this->publishedVehicle(Dealership::factory()->create());
        $payload = [
            'vehicle_id' => $vehicle->id, 'first_name' => 'Laura', 'last_name' => 'Matos', 'email' => 'laura@example.test',
            'collaborator_id' => $other->id, 'contact_authorized' => true,
        ];

        $this->actingAs($collaborator)->getJson('/api/v1/admin/vehicles')->assertForbidden();
        $this->getJson('/api/v1/collaborator/vehicles')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $vehicle->id);
        $this->postJson('/api/v1/collaborator/referrals', array_replace($payload, ['vehicle_id' => $outside->id]))->assertNotFound();
        $created = $this->postJson('/api/v1/collaborator/referrals', $payload)->assertCreated()
            ->assertJsonMissingPath('data.customer.email')->assertJsonMissingPath('data.collaborator');
        $id = $created->json('data.id');
        $this->assertDatabaseHas('leads', ['id' => $id, 'collaborator_id' => $collaborator->id, 'source' => 'referral']);
        $this->assertNotNull(Lead::findOrFail($id)->referral_contact_authorized_at);
        $this->postJson('/api/v1/collaborator/referrals', $payload)->assertUnprocessable();
        $this->actingAs($other)->getJson('/api/v1/collaborator/referrals')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/collaborator/referrals/'.$id)->assertNotFound();
    }

    public function test_a_preference_does_not_book_a_slot_until_staff_reviews_it(): void
    {
        $dealership = Dealership::factory()->create(['timezone' => 'America/New_York']);
        $collaborator = $this->userAt($dealership, UserRole::Collaborator);
        $admin = $this->userAt($dealership, UserRole::Admin);
        $vehicle = $this->publishedVehicle($dealership);
        $start = CarbonImmutable::now($dealership->timezone)->addDays(3)->setTime(10, 0);
        SellerAvailability::create([
            'seller_id' => $vehicle->seller_id, 'day_of_week' => $start->dayOfWeekIso,
            'start_time' => '09:00', 'end_time' => '12:00', 'slot_duration_minutes' => 60, 'is_active' => true,
        ]);
        $referral = $this->actingAs($collaborator)->postJson('/api/v1/collaborator/referrals', [
            'vehicle_id' => $vehicle->id, 'first_name' => 'Laura', 'last_name' => 'Matos', 'email' => 'laura@example.test', 'contact_authorized' => true,
        ])->assertCreated()->json('data.id');

        $this->patchJson('/api/v1/collaborator/referrals/'.$referral.'/appointment-preference', [
            'preferred_appointment_at' => $start->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.appointment', null);
        $this->assertDatabaseCount('appointments', 0);

        $this->actingAs($admin)->postJson('/api/v1/admin/referrals/'.$referral.'/appointment', [
            'start_at' => $start->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.appointment.status', 'pending');
        $this->assertDatabaseCount('appointments', 1);
        $this->actingAs($collaborator)->getJson('/api/v1/collaborator/referrals/'.$referral)->assertOk()
            ->assertJsonPath('data.appointment.status', 'pending');
    }

    public function test_only_approved_or_paid_own_bonuses_are_visible_to_the_collaborator(): void
    {
        $dealership = Dealership::factory()->create();
        $collaborator = $this->userAt($dealership, UserRole::Collaborator);
        $other = $this->userAt($dealership, UserRole::Collaborator);
        $admin = $this->userAt($dealership, UserRole::Admin);
        $vehicle = $this->publishedVehicle($dealership);
        $lead = Lead::factory()->create([
            'seller_id' => $vehicle->seller_id, 'vehicle_id' => $vehicle->id,
            'collaborator_id' => $collaborator->id, 'status' => 'won',
        ]);
        $sale = Sale::factory()->create(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'seller_id' => $vehicle->seller_id, 'vehicle_id' => $vehicle->id]);

        $bonus = $this->actingAs($admin)->postJson('/api/v1/admin/referral-bonuses', ['sale_id' => $sale->id, 'amount' => 125])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->actingAs($collaborator)->getJson('/api/v1/collaborator/earnings')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->patchJson('/api/v1/admin/referral-bonuses/'.$bonus, ['status' => 'paid'])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/referral-bonuses/'.$bonus, ['status' => 'approved'])->assertOk();
        $this->actingAs($other)->getJson('/api/v1/collaborator/earnings')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($collaborator)->getJson('/api/v1/collaborator/earnings')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'approved')->assertJsonMissingPath('data.0.sale_id');
    }
}
