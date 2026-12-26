<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Support\VehicleImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class UploadVehicleImageAction
{
    /**
     * Store an image of a vehicle and register it.
     *
     * The file is written before the row is created because the storage and the
     * database do not share a transaction. When the row cannot be created the
     * stored object is removed, so a failed upload does not leave an abandoned
     * file behind. The first image of a vehicle becomes its primary image.
     */
    public function execute(Vehicle $vehicle, UploadedFile $file, ?string $altText = null): VehicleImage
    {
        $mime = VehicleImageStorage::detectMime($file);
        $directory = VehicleImageStorage::directoryFor($vehicle);
        $fileName = VehicleImageStorage::fileNameFor(VehicleImageStorage::extensionFor($mime));
        $key = $directory.'/'.$fileName;
        $disk = VehicleImageStorage::disk();

        if ($disk->putFileAs($directory, $file, $fileName, ['visibility' => 'public']) === false) {
            throw new RuntimeException('The vehicle image could not be stored.');
        }

        try {
            return DB::transaction(function () use ($vehicle, $key, $altText, $disk): VehicleImage {
                Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();

                $hasPrimary = VehicleImage::where('vehicle_id', $vehicle->getKey())
                    ->where('is_primary', true)
                    ->exists();

                $nextOrder = (int) VehicleImage::where('vehicle_id', $vehicle->getKey())->max('display_order') + 1;

                return VehicleImage::create([
                    'vehicle_id' => $vehicle->getKey(),
                    'image_url' => $disk->url($key),
                    'storage_key' => $key,
                    'alt_text' => $altText,
                    'is_primary' => ! $hasPrimary,
                    'display_order' => $nextOrder,
                ]);
            });
        } catch (Throwable $exception) {
            $disk->delete($key);

            throw $exception;
        }
    }
}
