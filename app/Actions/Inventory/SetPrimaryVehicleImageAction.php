<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Support\Facades\DB;

final class SetPrimaryVehicleImageAction
{
    /**
     * Make an image the primary image of its vehicle.
     *
     * The vehicle row is locked so that concurrent requests are applied one
     * after the other. The partial unique index of the table remains the final
     * guarantee that a vehicle has at most one primary image.
     */
    public function execute(Vehicle $vehicle, VehicleImage $image): VehicleImage
    {
        return DB::transaction(function () use ($vehicle, $image): VehicleImage {
            Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();

            $locked = VehicleImage::where('vehicle_id', $vehicle->getKey())
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_primary) {
                return $locked;
            }

            VehicleImage::where('vehicle_id', $vehicle->getKey())
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            $locked->update(['is_primary' => true]);

            return $locked;
        });
    }
}
