<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Vehicle;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Storage rules shared by the vehicle image operations.
 *
 * The content of the uploaded file is inspected before it is stored: the
 * extension of the stored object is derived from the detected mime type and
 * never from the name supplied by the client.
 */
final class VehicleImageStorage
{
    /**
     * Extensions that each allowed mime type may use.
     *
     * @var array<string, list<string>>
     */
    private const EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public static function disk(): FilesystemAdapter
    {
        /**
         * The facade is typed against the filesystem contract, which does not
         * declare url(). The manager always returns the concrete adapter.
         *
         * @var FilesystemAdapter $disk
         */
        $disk = Storage::disk((string) config('vehicle_images.disk'));

        return $disk;
    }

    /**
     * Assert that the uploaded file holds an allowed image and return its mime type.
     */
    public static function detectMime(UploadedFile $file): string
    {
        $maxKilobytes = (int) config('vehicle_images.max_size_kilobytes');

        if ($file->getSize() > $maxKilobytes * 1024) {
            throw ValidationException::withMessages([
                'image' => ["The image must not be larger than {$maxKilobytes} kilobytes."],
            ]);
        }

        $info = @getimagesize($file->getRealPath());
        $mime = is_array($info) ? ($info['mime'] ?? null) : null;

        if (! is_string($mime) || ! self::isAllowed($mime)) {
            throw ValidationException::withMessages([
                'image' => ['The file must contain a JPEG, PNG or WebP image.'],
            ]);
        }

        return $mime;
    }

    /**
     * Extension used to name the stored object.
     */
    public static function extensionFor(string $mime): string
    {
        return self::EXTENSIONS[$mime][0]
            ?? throw new InvalidArgumentException("Unsupported image mime type: {$mime}.");
    }

    /**
     * Extensions accepted by the request validation.
     *
     * They are derived from the configured mime types so that the validation
     * rule and the content inspection cannot drift apart.
     *
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        $extensions = [];

        foreach ((array) config('vehicle_images.mimes') as $mime) {
            foreach (self::EXTENSIONS[$mime] ?? [] as $extension) {
                $extensions[] = $extension;
            }
        }

        return array_values(array_unique($extensions));
    }

    /**
     * Build the directory that holds the images of a vehicle.
     */
    public static function directoryFor(Vehicle $vehicle): string
    {
        return trim((string) config('vehicle_images.directory'), '/').'/'.$vehicle->getKey();
    }

    public static function fileNameFor(string $extension): string
    {
        return Str::uuid().'.'.$extension;
    }

    private static function isAllowed(string $mime): bool
    {
        return isset(self::EXTENSIONS[$mime])
            && in_array($mime, (array) config('vehicle_images.mimes'), true);
    }
}
