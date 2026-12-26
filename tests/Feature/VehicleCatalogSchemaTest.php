<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\VehicleModel;
use App\Models\VehicleTrim;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleCatalogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_and_trims_are_scoped_to_their_parents(): void
    {
        $firstBrand = Brand::create(['name' => 'Toyota']);
        $secondBrand = Brand::create(['name' => 'Honda']);
        $firstModel = $firstBrand->models()->create(['name' => 'Example']);
        $secondModel = $secondBrand->models()->create(['name' => 'Example']);
        $trim = $firstModel->trims()->create(['name' => 'Limited']);

        $this->assertTrue($trim->vehicleModel->is($firstModel));
        $this->assertTrue($firstModel->brand->is($firstBrand));
        $this->assertTrue($secondModel->brand->is($secondBrand));
        $this->assertTrue($firstBrand->fresh()->is_active);
    }

    public function test_a_model_name_must_be_unique_within_a_brand(): void
    {
        $brand = Brand::create(['name' => 'Toyota']);
        $brand->models()->create(['name' => 'Camry']);

        $this->expectException(QueryException::class);
        $brand->models()->create(['name' => 'Camry']);
    }

    public function test_a_trim_name_must_be_unique_within_a_model(): void
    {
        $brand = Brand::create(['name' => 'Toyota']);
        $model = $brand->models()->create(['name' => 'Camry']);
        $model->trims()->create(['name' => 'LE']);

        $this->expectException(QueryException::class);
        $model->trims()->create(['name' => 'LE']);
    }

    public function test_a_brand_with_models_cannot_be_deleted(): void
    {
        $brand = Brand::create(['name' => 'Toyota']);
        VehicleModel::create(['brand_id' => $brand->id, 'name' => 'Camry']);

        $this->expectException(QueryException::class);
        $brand->delete();
    }

    public function test_a_trim_requires_an_existing_model(): void
    {
        $this->expectException(QueryException::class);
        VehicleTrim::create(['vehicle_model_id' => 999999, 'name' => 'LE']);
    }

    public function test_catalog_seeding_can_be_repeated_without_creating_users_or_duplicate_entries(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('brands', 12);
        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseHas('roles', ['name' => 'collaborator']);
        $this->assertDatabaseCount('vehicle_models', 1);
        $this->assertDatabaseCount('vehicle_trims', 1);
        $this->assertDatabaseCount('vehicle_features', 11);
        $this->assertDatabaseCount('users', 0);
    }
}
