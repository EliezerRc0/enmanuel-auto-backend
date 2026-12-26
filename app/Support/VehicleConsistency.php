<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Vehicle;
use App\Models\VehicleTrim;
use Illuminate\Validation\ValidationException;

/**
 * Invariants that a vehicle row must satisfy before it is persisted.
 *
 * The database enforces the same rules through unique indexes and composite
 * foreign keys. Checking them here turns a constraint violation into a field
 * level validation error instead of a conflict response.
 */
final class VehicleConsistency
{
    /**
     * Assert that the VIN and the stock number of the vehicle are available.
     *
     * Soft deleted vehicles keep their identifiers, so they are included in
     * the lookup: the unique indexes of the table are not partial.
     */
    public static function assertIdentifiersAvailable(Vehicle $vehicle): void
    {
        $ignoreId = $vehicle->exists ? $vehicle->getKey() : null;

        $vinTaken = Vehicle::withTrashed()
            ->where('vin', $vehicle->vin)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($vinTaken) {
            throw ValidationException::withMessages([
                'vin' => ['The VIN is already registered.'],
            ]);
        }

        $stockTaken = Vehicle::withTrashed()
            ->where('dealership_id', $vehicle->dealership_id)
            ->where('stock_number', $vehicle->stock_number)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($stockTaken) {
            throw ValidationException::withMessages([
                'stock_number' => ['The stock number is already used in this dealership.'],
            ]);
        }
    }

    /**
     * Assert that the selected trim belongs to the selected model.
     */
    public static function assertTrimMatchesModel(Vehicle $vehicle): void
    {
        if ($vehicle->vehicle_trim_id === null) {
            return;
        }

        $trim = VehicleTrim::find($vehicle->vehicle_trim_id);

        if ($trim === null || (int) $trim->vehicle_model_id !== (int) $vehicle->vehicle_model_id) {
            throw ValidationException::withMessages([
                'vehicle_trim_id' => ['The trim does not belong to the selected model.'],
            ]);
        }
    }
}
