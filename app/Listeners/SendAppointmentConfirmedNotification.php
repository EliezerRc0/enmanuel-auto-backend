<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AppointmentConfirmed;
use App\Notifications\AppointmentConfirmedNotification;
use Illuminate\Support\Facades\Notification;

class SendAppointmentConfirmedNotification
{
    public function handle(AppointmentConfirmed $event): void
    {
        $email = $event->appointment->customer()->value('email');

        if ($email === null) {
            return;
        }

        Notification::route('mail', $email)->notify(new AppointmentConfirmedNotification($event->appointment));
    }
}
