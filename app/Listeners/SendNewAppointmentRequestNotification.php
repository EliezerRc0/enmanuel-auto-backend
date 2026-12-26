<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AppointmentScheduled;
use App\Notifications\NewAppointmentRequestNotification;

class SendNewAppointmentRequestNotification
{
    public function handle(AppointmentScheduled $event): void
    {
        $seller = $event->appointment->seller()->with('user')->first();

        $seller?->user?->notify(new NewAppointmentRequestNotification($event->appointment));
    }
}
