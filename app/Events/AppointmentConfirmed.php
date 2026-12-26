<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when the seller confirms an appointment.
 *
 * The event is dispatched after the surrounding transaction commits, so a
 * rolled back confirmation never reaches a listener.
 */
final class AppointmentConfirmed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Appointment $appointment) {}
}
