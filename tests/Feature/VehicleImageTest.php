<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleImageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A valid 1x1 PNG, used so that the tests do not depend on the GD extension.
     */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('vehicle_images.disk'));
    }

    private function png(string $name = 'car.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    public function test_the_first_image_of_a_vehicle_becomes_the_primary_one(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);

        $response = $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/vehicles/'.$vehicle->id.'/images', [
                'image' => $this->png(),
                'alt_text' => 'Front view',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_primary', true)
            ->assertJsonPath('data.alt_text', 'Front view');

        $image = VehicleImage::findOrFail($response->json('data.id'));
        Storage::disk(config('vehicle_images.disk'))->assertExists($image->storage_key);
        $this->assertStringEndsWith('.png', $image->storage_key);
        $this->assertSame(0, (int) $image->display_order);
    }

    public function test_a_file_that_is_not_an_allowed_image_is_rejected(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/images';

        $this->actingAs($seller->user->fresh())
            ->postJson($url, ['image' => UploadedFile::fake()->createWithContent('car.png', 'not an image')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');

        $this->actingAs($seller->user->fresh())
            ->postJson($url, ['image' => UploadedFile::fake()->create('car.exe', 10, 'application/x-msdownload')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');

        $this->assertDatabaseCount('vehicle_images', 0);
        $this->assertSame([], Storage::disk(config('vehicle_images.disk'))->allFiles());
    }

    public function test_a_file_larger_than_the_limit_is_rejected(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/vehicles/'.$vehicle->id.'/images', [
                'image' => UploadedFile::fake()->create('car.png', config('vehicle_images.max_size_kilobytes') + 1, 'image/png'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');
    }

    public function test_only_one_image_stays_primary(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/images';

        $first = $this->actingAs($actor)->postJson($url, ['image' => $this->png('one.png')])->json('data.id');
        $second = $this->actingAs($actor)->postJson($url, ['image' => $this->png('two.png')])
            ->assertCreated()
            ->assertJsonPath('data.is_primary', false)
            ->json('data.id');

        $this->actingAs($actor)->patchJson($url.'/'.$second.'/primary')
            ->assertOk()
            ->assertJsonPath('data.is_primary', true);

        $this->assertFalse(VehicleImage::findOrFail($first)->is_primary);
        $this->assertTrue(VehicleImage::findOrFail($second)->is_primary);
        $this->assertSame(1, VehicleImage::where('vehicle_id', $vehicle->id)->where('is_primary', true)->count());
    }

    public function test_images_are_reordered_with_a_complete_list(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/images';

        $first = $this->actingAs($actor)->postJson($url, ['image' => $this->png('one.png')])->json('data.id');
        $second = $this->actingAs($actor)->postJson($url, ['image' => $this->png('two.png')])->json('data.id');

        $this->actingAs($actor)->patchJson($url.'/reorder', ['images' => [$second, $first]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('data.1.id', $first);

        $this->assertSame(0, (int) VehicleImage::findOrFail($second)->display_order);
        $this->assertSame(1, (int) VehicleImage::findOrFail($first)->display_order);

        $this->actingAs($actor)->patchJson($url.'/reorder', ['images' => [$second]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('images');
    }

    public function test_deleting_the_primary_image_promotes_the_next_one_and_removes_the_file(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/vehicles/'.$vehicle->id.'/images';

        $first = VehicleImage::findOrFail(
            $this->actingAs($actor)->postJson($url, ['image' => $this->png('one.png')])->json('data.id')
        );
        $second = VehicleImage::findOrFail(
            $this->actingAs($actor)->postJson($url, ['image' => $this->png('two.png')])->json('data.id')
        );

        $this->actingAs($actor)->deleteJson($url.'/'.$first->id)->assertOk();

        $this->assertDatabaseMissing('vehicle_images', ['id' => $first->id]);
        Storage::disk(config('vehicle_images.disk'))->assertMissing($first->storage_key);
        $this->assertTrue($second->fresh()->is_primary);
    }

    public function test_an_image_of_another_vehicle_is_not_found(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $foreign = Vehicle::factory()->create();
        $image = $foreign->images()->create([
            'image_url' => 'https://example.test/foreign.png',
            'storage_key' => 'vehicles/'.$foreign->id.'/foreign.png',
            'is_primary' => true,
        ]);

        $this->actingAs($seller->user->fresh())
            ->deleteJson('/api/v1/admin/vehicles/'.$vehicle->id.'/images/'.$image->id)
            ->assertNotFound();

        $this->assertDatabaseHas('vehicle_images', ['id' => $image->id]);
    }

    public function test_a_seller_cannot_manage_the_images_of_another_seller(): void
    {
        $seller = Seller::factory()->create();
        $other = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $other->id]);

        $this->actingAs($seller->user->fresh())
            ->postJson('/api/v1/admin/vehicles/'.$vehicle->id.'/images', ['image' => $this->png()])
            ->assertNotFound();

        $this->assertDatabaseCount('vehicle_images', 0);
    }
}
