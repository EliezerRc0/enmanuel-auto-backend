<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeVehicleStatusAction
{
    /**
     * Move a vehicle to another status of its lifecycle.
     *
     * The `sold` status is reserved for the sale registration, which also
     * creates the sale record and resolves the related appointments. A vehicle
     * that is no longer available or that returns to a draft is unpublished so
     * that the public catalog never shows a vehicle that cannot be bought.
     */
    public function execute(Vehicle $vehicle, VehicleStatus $next): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $next): Vehicle {
            $locked = Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            $current = $locked->status;

            if ($next === VehicleStatus::Sold) {
                throw ValidationException::withMessages([
                    'status' => ['A vehicle is marked as sold by registering a sale.'],
                ]);
            }

            if (! $current->canTransitionTo($next)) {
                throw ValidationException::withMessages([
                    'status' => ["The vehicle cannot move from {$current->value} to {$next->value}."],
                ]);
            }

            $locked->status = $next;

            if (in_array($next, [VehicleStatus::Draft, VehicleStatus::Unavailable], true)) {
                $locked->is_published = false;
                $locked->published_at = null;
            }

            $locked->save();

            return $locked;
        });
    }
}
