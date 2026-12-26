<?php

namespace Tests\Feature;

use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSellerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_seller_in_their_own_dealership(): void
    {
        $dealer = Dealership::factory()->create();
        $other = Dealership::factory()->create();
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'dealership_id' => $dealer->id])->fresh();
        $user = User::factory()->create(['dealership_id' => $dealer->id]);

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/sellers', [
            'user_id' => $user->id, 'dealership_id' => $other->id, 'display_name' => 'Ana', 'slug' => 'ana',
        ])->assertCreated();
        $this->assertDatabaseHas('sellers', ['id' => $response->json('data.id'), 'dealership_id' => $dealer->id]);
    }

    public function test_admin_cannot_access_or_attach_a_user_from_another_dealership(): void
    {
        $dealer = Dealership::factory()->create();
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'dealership_id' => $dealer->id])->fresh();
        $other = Seller::factory()->create();
        $foreignUser = User::factory()->create(['dealership_id' => $other->dealership_id]);

        $this->actingAs($admin)->getJson('/api/v1/admin/sellers/'.$other->id)->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/admin/sellers')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->postJson('/api/v1/admin/sellers', [
            'user_id' => $foreignUser->id, 'display_name' => 'Foreign', 'slug' => 'foreign',
        ])->assertNotFound();
    }

    public function test_seller_cannot_manage_seller_profiles(): void
    {
        $seller = Seller::factory()->create();
        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/sellers')->assertForbidden();
    }
}
