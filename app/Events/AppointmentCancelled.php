<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when an appointment is cancelled, either by the seller or by the
 * expiration of a pending request.
 *
 * The event is dispatched after the surrounding transaction commits, so a
 * rolled back cancellation never reaches a listener.
 */
final class AppointmentCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Appointment $appointment) {}
}
