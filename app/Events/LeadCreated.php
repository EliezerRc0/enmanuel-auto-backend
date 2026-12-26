<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Lead;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when a visitor submits a new lead.
 *
 * The event is dispatched after the surrounding transaction commits, so a
 * rolled back lead never reaches a listener.
 */
final class LeadCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Lead $lead) {}
}
