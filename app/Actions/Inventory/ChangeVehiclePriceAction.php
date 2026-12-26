<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Events\VehiclePriceChanged;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePriceHistory;
use Illuminate\Support\Facades\DB;

final class ChangeVehiclePriceAction
{
    /**
     * Change the price of a vehicle and record the change in its history.
     *
     * The vehicle row is locked so that two concurrent changes are applied in
     * order and each history entry keeps the price that was actually replaced.
     * A request that repeats the current price is a no-op and does not create
     * a history entry.
     */
    public function execute(User $actor, Vehicle $vehicle, string $newPrice, ?string $reason = null): Vehicle
    {
        return DB::transaction(function () use ($actor, $vehicle, $newPrice, $reason): Vehicle {
            $locked = Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            $previousPrice = $locked->price;

            if (round((float) $previousPrice, 2) === round((float) $newPrice, 2)) {
                return $locked;
            }

            $locked->price = $newPrice;
            $locked->save();

            VehiclePriceHistory::create([
                'vehicle_id' => $locked->getKey(),
                'previous_price' => $previousPrice,
                'new_price' => $newPrice,
                'changed_by_user_id' => $actor->getKey(),
                'reason' => $reason,
            ]);

            event(new VehiclePriceChanged($locked, (string) $previousPrice, (string) $locked->price));

            return $locked;
        });
    }
}
