<?php

namespace Tests\Unit;

use App\Support\VehicleImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VehicleImageStorageTest extends TestCase
{
    /** A valid 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';

    /** A valid 1x1 GIF, which is an image outside the allowed types. */
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function test_the_mime_type_is_read_from_the_content_of_the_file(): void
    {
        $file = UploadedFile::fake()->createWithContent('car.png', base64_decode(self::PNG));

        $this->assertSame('image/png', VehicleImageStorage::detectMime($file));
    }

    public function test_a_file_that_does_not_contain_an_image_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        VehicleImageStorage::detectMime(
            UploadedFile::fake()->createWithContent('car.png', 'this is not an image')
        );
    }

    public function test_an_image_outside_the_allowed_types_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        VehicleImageStorage::detectMime(
            UploadedFile::fake()->createWithContent('car.gif', base64_decode(self::GIF))
        );
    }

    public function test_a_file_larger_than_the_configured_limit_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        VehicleImageStorage::detectMime(
            UploadedFile::fake()->create('car.png', config('vehicle_images.max_size_kilobytes') + 1, 'image/png')
        );
    }

    public function test_the_stored_extension_comes_from_the_detected_mime_type(): void
    {
        $this->assertSame('jpg', VehicleImageStorage::extensionFor('image/jpeg'));
        $this->assertSame('png', VehicleImageStorage::extensionFor('image/png'));
        $this->assertSame('webp', VehicleImageStorage::extensionFor('image/webp'));
    }
}
