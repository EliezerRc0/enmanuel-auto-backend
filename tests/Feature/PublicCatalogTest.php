<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Seller;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function published(Seller $seller, array $overrides = []): Vehicle
    {
        return Vehicle::factory()->create(array_merge([
            'seller_id' => $seller->id,
            'status' => 'available',
            'is_published' => true,
            'published_at' => now(),
        ], $overrides));
    }

    public function test_unpublished_and_sold_vehicles_are_not_public(): void
    {
        $seller = Seller::factory()->create();
        $published = $this->published($seller);
        $draft = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'draft']);
        $sold = $this->published($seller, ['status' => 'sold']);

        $this->getJson('/api/v1/vehicles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);

        $this->getJson('/api/v1/vehicles/'.$published->slug)
            ->assertOk()
            ->assertJsonPath('data.slug', $published->slug);

        $this->getJson('/api/v1/vehicles/'.$draft->slug)->assertNotFound();
        $this->getJson('/api/v1/vehicles/'.$sold->slug)->assertNotFound();
    }

    public function test_the_public_vehicle_does_not_expose_internal_data(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = $this->published($seller);

        $this->getJson('/api/v1/vehicles/'.$vehicle->slug)
            ->assertOk()
            ->assertJsonMissingPath('data.stock_number')
            ->assertJsonMissingPath('data.seller_id')
            ->assertJsonMissingPath('data.dealership_id')
            ->assertJsonMissingPath('data.seller.user_id')
            ->assertJsonMissingPath('data.seller.is_active')
            ->assertJsonPath('data.seller.slug', $seller->slug);
    }

    public function test_filters_are_combined(): void
    {
        $seller = Seller::factory()->create();
        $toyota = Brand::firstOrCreate(['name' => 'Toyota']);
        $honda = Brand::firstOrCreate(['name' => 'Honda']);
        $camry = $toyota->models()->firstOrCreate(['name' => 'Camry']);
        $crv = $honda->models()->firstOrCreate(['name' => 'CR-V']);

        $sedan = $this->published($seller, [
            'vehicle_model_id' => $camry->id, 'body_type' => 'sedan', 'price' => '24000.00',
            'year' => 2022, 'mileage' => 12000, 'is_featured' => false,
        ]);
        $suv = $this->published($seller, [
            'vehicle_model_id' => $crv->id, 'body_type' => 'suv', 'price' => '32000.00',
            'year' => 2023, 'mileage' => 40000, 'is_featured' => true,
        ]);

        $this->getJson('/api/v1/vehicles?brand=honda&body_type=suv&max_price=35000')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $suv->id);
        $this->getJson('/api/v1/vehicles?brand=toyota&body_type=suv')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/vehicles?max_price=25000')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sedan->id);
        $this->getJson('/api/v1/vehicles?min_year=2023')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $suv->id);
        $this->getJson('/api/v1/vehicles?max_mileage=20000')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sedan->id);
        $this->getJson('/api/v1/vehicles?featured=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $suv->id);
        $this->getJson('/api/v1/vehicles?search=camry')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sedan->id);
        $this->getJson('/api/v1/vehicles?seller='.$seller->slug)
            ->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/vehicles?model=CR-V&trim=missing')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_sorting_is_limited_to_the_allowed_options(): void
    {
        $seller = Seller::factory()->create();
        $cheap = $this->published($seller, ['price' => '15000.00', 'year' => 2019, 'mileage' => 60000]);
        $expensive = $this->published($seller, ['price' => '45000.00', 'year' => 2024, 'mileage' => 5000]);

        $this->getJson('/api/v1/vehicles?sort=price_asc')->assertOk()->assertJsonPath('data.0.id', $cheap->id);
        $this->getJson('/api/v1/vehicles?sort=price_desc')->assertOk()->assertJsonPath('data.0.id', $expensive->id);
        $this->getJson('/api/v1/vehicles?sort=year_asc')->assertOk()->assertJsonPath('data.0.id', $cheap->id);
        $this->getJson('/api/v1/vehicles?sort=year_desc')->assertOk()->assertJsonPath('data.0.id', $expensive->id);
        $this->getJson('/api/v1/vehicles?sort=mileage_asc')->assertOk()->assertJsonPath('data.0.id', $expensive->id);

        $this->getJson('/api/v1/vehicles?sort=price')->assertStatus(422)->assertJsonValidationErrors('sort');
    }

    public function test_pagination_is_bounded_and_uses_the_documented_shape(): void
    {
        $seller = Seller::factory()->create();
        $this->published($seller);
        $this->published($seller);

        $this->getJson('/api/v1/vehicles?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure([
                'data',
                'links',
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/v1/vehicles?per_page=500')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson('/api/v1/vehicles?page=0')->assertStatus(422)->assertJsonValidationErrors('page');
    }

    public function test_the_public_seller_profile_only_lists_published_vehicles(): void
    {
        $seller = Seller::factory()->create(['display_name' => 'Ana', 'slug' => 'ana']);
        $published = $this->published($seller);
        Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'draft']);

        $this->getJson('/api/v1/sellers/ana')
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Ana')
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.is_active');

        $this->getJson('/api/v1/sellers/ana/vehicles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);

        $this->getJson('/api/v1/sellers/unknown')->assertNotFound();

        $seller->update(['is_active' => false]);
        $this->getJson('/api/v1/sellers/ana')->assertNotFound();
        $this->getJson('/api/v1/sellers/ana/vehicles')->assertNotFound();
    }

    public function test_only_active_catalog_entries_are_public(): void
    {
        $toyota = Brand::create(['name' => 'Toyota', 'is_active' => true]);
        $inactive = Brand::create(['name' => 'Retired Brand', 'is_active' => false]);
        $camry = $toyota->models()->create(['name' => 'Camry']);
        $hidden = $toyota->models()->create(['name' => 'Hidden', 'is_active' => false]);
        $camry->trims()->create(['name' => 'LE']);

        $this->getJson('/api/v1/brands')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Toyota');

        $this->getJson('/api/v1/brands/'.$toyota->id.'/models')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Camry');

        $this->getJson('/api/v1/models/'.$camry->id.'/trims')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'LE');

        $this->getJson('/api/v1/brands/'.$inactive->id.'/models')->assertNotFound();
        $this->getJson('/api/v1/models/'.$hidden->id.'/trims')->assertNotFound();
    }
}
