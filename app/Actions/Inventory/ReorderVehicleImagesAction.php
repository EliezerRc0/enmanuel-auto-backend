<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReorderVehicleImagesAction
{
    /**
     * Apply a new display order to the images of a vehicle.
     *
     * The payload must list every image of the vehicle exactly once: a partial
     * list would leave the remaining images with an ambiguous position.
     *
     * @param  list<string>  $imageIds
     */
    public function execute(Vehicle $vehicle, array $imageIds): void
    {
        DB::transaction(function () use ($vehicle, $imageIds): void {
            Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();

            $existing = VehicleImage::where('vehicle_id', $vehicle->getKey())
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $missing = array_diff($existing, $imageIds);
            $unknown = array_diff($imageIds, $existing);

            if ($missing !== [] || $unknown !== []) {
                throw ValidationException::withMessages([
                    'images' => ['The list must contain every image of the vehicle exactly once.'],
                ]);
            }

            foreach ($imageIds as $order => $imageId) {
                VehicleImage::whereKey($imageId)->update(['display_order' => $order]);
            }
        });
    }
}
