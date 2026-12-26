<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Vehicle;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when a vehicle becomes visible in the public catalog.
 *
 * The event is dispatched after the surrounding transaction commits, so a
 * rolled back publication never reaches a listener.
 */
final class VehiclePublished implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Vehicle $vehicle) {}
}
