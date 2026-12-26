<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\VehicleStatus;
use App\Events\VehiclePublished;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PublishVehicleAction
{
    /**
     * Publish or unpublish a vehicle.
     *
     * Only a vehicle that can still be bought is published. `published_at`
     * holds the start of the current publication, so it is cleared when the
     * vehicle is unpublished and set again when it is published back. Repeating
     * the current state is a no-op and does not raise the event.
     */
    public function execute(Vehicle $vehicle, bool $publish): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $publish): Vehicle {
            $locked = Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();

            if ($publish && ! in_array($locked->status, [VehicleStatus::Available, VehicleStatus::Reserved], true)) {
                throw ValidationException::withMessages([
                    'is_published' => ['Only an available or reserved vehicle can be published.'],
                ]);
            }

            if ($locked->is_published === $publish) {
                return $locked;
            }

            $locked->is_published = $publish;
            $locked->published_at = $publish ? now() : null;
            $locked->save();

            if ($publish) {
                event(new VehiclePublished($locked));
            }

            return $locked;
        });
    }
}
