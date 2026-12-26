<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'super_admin'])->id])->fresh();
    }

    private function admin(): User
    {
        $dealership = Dealership::factory()->create();

        return User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'admin'])->id,
            'dealership_id' => $dealership->id,
        ])->fresh();
    }

    public function test_only_a_super_admin_can_change_the_catalogs(): void
    {
        $super = $this->superAdmin();
        $admin = $this->admin();
        $seller = Seller::factory()->create();

        $this->actingAs($super)->postJson('/api/v1/admin/brands', ['name' => 'Toyota'])->assertCreated();
        $this->actingAs($admin)->postJson('/api/v1/admin/brands', ['name' => 'Honda'])->assertForbidden();
        $this->actingAs($seller->user->fresh())->postJson('/api/v1/admin/brands', ['name' => 'Ford'])->assertForbidden();

        $this->assertDatabaseCount('brands', 1);
    }

    public function test_every_member_of_the_staff_can_read_the_catalogs(): void
    {
        $brand = Brand::create(['name' => 'Toyota']);
        $model = $brand->models()->create(['name' => 'Camry']);
        $model->trims()->create(['name' => 'LE']);
        $admin = $this->admin();
        $seller = Seller::factory()->create();

        foreach ([$admin, $seller->user->fresh()] as $actor) {
            $this->actingAs($actor)->getJson('/api/v1/admin/brands')->assertOk()->assertJsonCount(1, 'data');
            $this->actingAs($actor)->getJson('/api/v1/admin/brands/'.$brand->id)->assertOk();
            $this->actingAs($actor)->getJson('/api/v1/admin/models?brand_id='.$brand->id)->assertOk()->assertJsonCount(1, 'data');
            $this->actingAs($actor)->getJson('/api/v1/admin/trims?vehicle_model_id='.$model->id)->assertOk()->assertJsonCount(1, 'data');
            $this->actingAs($actor)->getJson('/api/v1/admin/features')->assertOk();
        }
    }

    public function test_catalog_entries_are_unique_per_parent(): void
    {
        $super = $this->superAdmin();
        $brand = Brand::create(['name' => 'Toyota']);
        $other = Brand::create(['name' => 'Honda']);
        $model = $brand->models()->create(['name' => 'Camry']);

        $this->actingAs($super)->postJson('/api/v1/admin/brands', ['name' => 'Toyota'])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->actingAs($super)->postJson('/api/v1/admin/models', ['brand_id' => $brand->id, 'name' => 'Camry'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($super)->postJson('/api/v1/admin/models', ['brand_id' => $other->id, 'name' => 'Camry'])
            ->assertCreated();

        $this->actingAs($super)->postJson('/api/v1/admin/trims', ['vehicle_model_id' => $model->id, 'name' => 'LE'])
            ->assertCreated();
        $this->actingAs($super)->postJson('/api/v1/admin/trims', ['vehicle_model_id' => $model->id, 'name' => 'LE'])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->actingAs($super)->postJson('/api/v1/admin/features', ['name' => 'Sunroof', 'category' => 'Comfort'])
            ->assertCreated();
    }

    public function test_catalog_entries_are_updated_but_never_deleted(): void
    {
        $super = $this->superAdmin();
        $brand = Brand::create(['name' => 'Toyota']);
        $model = $brand->models()->create(['name' => 'Camry']);

        $this->actingAs($super)->patchJson('/api/v1/admin/brands/'.$brand->id, ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($super)->patchJson('/api/v1/admin/models/'.$model->id, ['name' => 'Corolla'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Corolla');

        $this->actingAs($super)->deleteJson('/api/v1/admin/brands/'.$brand->id)->assertStatus(405);
        $this->assertDatabaseHas('brands', ['id' => $brand->id]);
    }

    public function test_catalog_administration_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/brands')->assertUnauthorized();
        $this->postJson('/api/v1/admin/brands', ['name' => 'Toyota'])->assertUnauthorized();
    }
}
