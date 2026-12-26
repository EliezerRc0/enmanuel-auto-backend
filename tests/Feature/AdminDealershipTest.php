<?php

namespace Tests\Feature;

use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDealershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_and_update_a_dealership(): void
    {
        $role = Role::firstOrCreate(['name' => 'super_admin']);
        $user = User::factory()->create(['role_id' => $role->id])->fresh();
        $response = $this->actingAs($user)->postJson('/api/v1/admin/dealerships', ['name' => 'Miami Motors'])->assertCreated();
        $this->actingAs($user)->patchJson('/api/v1/admin/dealerships/'.$response->json('data.id'), ['city' => 'Miami'])->assertOk()->assertJsonPath('data.city', 'Miami');
    }

    public function test_admin_can_view_only_their_dealership_and_cannot_create_one(): void
    {
        $dealer = Dealership::factory()->create();
        $other = Dealership::factory()->create();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $role->id, 'dealership_id' => $dealer->id])->fresh();

        $this->actingAs($admin)->getJson('/api/v1/admin/dealerships')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin)->getJson('/api/v1/admin/dealerships/'.$other->id)->assertNotFound();
        $this->actingAs($admin)->postJson('/api/v1/admin/dealerships', ['name' => 'Other'])->assertForbidden();
    }

    public function test_seller_cannot_list_dealerships(): void
    {
        $seller = Seller::factory()->create();

        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/dealerships')->assertForbidden();
    }
}
