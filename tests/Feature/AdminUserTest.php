<?php

namespace Tests\Feature;

use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_seller_in_their_dealership(): void
    {
        $dealership = Dealership::factory()->create();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $role->id, 'dealership_id' => $dealership->id])->fresh();

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/users', [
            'first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ANA@example.test',
            'password' => 'secure-password', 'role' => 'seller',
        ])->assertCreated()->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', ['id' => $response->json('data.id'), 'email' => 'ana@example.test', 'dealership_id' => $dealership->id]);
    }

    public function test_admin_cannot_promote_or_view_another_dealerships_user(): void
    {
        $dealership = Dealership::factory()->create();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $role->id, 'dealership_id' => $dealership->id])->fresh();
        $otherSeller = Seller::factory()->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/users/'.$otherSeller->user_id)->assertNotFound();
        $this->actingAs($admin)->postJson('/api/v1/admin/users', [
            'first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test',
            'password' => 'secure-password', 'role' => 'super_admin',
        ])->assertUnprocessable();
    }

    public function test_sellers_cannot_manage_users(): void
    {
        $seller = Seller::factory()->create();

        $this->actingAs($seller->user->fresh())->getJson('/api/v1/admin/users')->assertForbidden();
    }
}
