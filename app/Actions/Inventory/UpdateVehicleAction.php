<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Vehicle;
use App\Support\Slug;
use App\Support\VehicleConsistency;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class UpdateVehicleAction
{
    /**
     * Update the descriptive attributes of a vehicle.
     *
     * The seller, the dealership and the price are not part of this operation:
     * the first two would break the consistency of the leads, appointments and
     * sales that reference the vehicle, and the price must be changed through
     * the price operation so that the history is always recorded.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Vehicle $vehicle, array $data): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $data): Vehicle {
            $locked = Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            $featureIds = Arr::pull($data, 'feature_ids');

            $locked->fill(Arr::except($data, ['seller_id', 'dealership_id', 'price', 'status', 'is_published', 'published_at', 'slug']));

            if (array_key_exists('vin', $data)) {
                $locked->vin = Slug::vin($data['vin']);
            }

            if (array_key_exists('stock_number', $data)) {
                $locked->stock_number = Slug::stockNumber($data['stock_number']);
            }

            if (array_key_exists('slug', $data) && $data['slug'] !== null) {
                $locked->slug = Slug::uniqueFor('vehicles', 'slug', $data['slug'], $locked->getKey());
            }

            VehicleConsistency::assertTrimMatchesModel($locked);
            VehicleConsistency::assertIdentifiersAvailable($locked);

            $locked->save();

            if ($featureIds !== null) {
                $locked->features()->sync($featureIds);
            }

            return $locked;
        });
    }
}
