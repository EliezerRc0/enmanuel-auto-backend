<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Vehicle;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when the price of a vehicle changes and the history entry is stored.
 *
 * The event is dispatched after the surrounding transaction commits, so a
 * rolled back price change never reaches a listener.
 */
final class VehiclePriceChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Vehicle $vehicle,
        public readonly string $previousPrice,
        public readonly string $newPrice,
    ) {}
}
