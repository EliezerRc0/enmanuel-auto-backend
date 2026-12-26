<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Sale;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when a sale is registered.
 *
 * The event is dispatched after the surrounding transaction commits, so a
 * rolled back sale never reaches a listener.
 */
final class SaleRegistered implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Sale $sale) {}
}
