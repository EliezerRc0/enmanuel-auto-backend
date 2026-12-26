<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Support\VehicleImageStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class DeleteVehicleImageAction
{
    /**
     * Delete an image of a vehicle.
     *
     * The row is removed first so that the catalog never points to a file that
     * is being deleted. When the removed image was the primary one, the next
     * image in display order is promoted. A file that cannot be removed from
     * the storage is logged for the orphan recovery procedure described in
     * docs/architecture.md.
     */
    public function execute(Vehicle $vehicle, VehicleImage $image): void
    {
        $key = $image->storage_key;

        DB::transaction(function () use ($vehicle, $image): void {
            Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();

            $locked = VehicleImage::where('vehicle_id', $vehicle->getKey())
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $wasPrimary = $locked->is_primary;
            $locked->delete();

            if ($wasPrimary) {
                $next = VehicleImage::where('vehicle_id', $vehicle->getKey())
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->first();

                $next?->update(['is_primary' => true]);
            }
        });

        if (! VehicleImageStorage::disk()->delete($key)) {
            Log::warning('A vehicle image file could not be removed from storage.', [
                'storage_key' => $key,
            ]);
        }
    }
}
