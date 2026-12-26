<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AppointmentCancelled;
use App\Notifications\AppointmentCancelledNotification;
use Illuminate\Support\Facades\Notification;

class SendAppointmentCancelledNotification
{
    public function handle(AppointmentCancelled $event): void
    {
        $email = $event->appointment->customer()->value('email');

        if ($email === null) {
            return;
        }

        Notification::route('mail', $email)->notify(new AppointmentCancelledNotification($event->appointment));
    }
}
