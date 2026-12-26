<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AppointmentRescheduled;
use App\Notifications\AppointmentRescheduledNotification;
use Illuminate\Support\Facades\Notification;

class SendAppointmentRescheduledNotification
{
    public function handle(AppointmentRescheduled $event): void
    {
        $email = $event->appointment->customer()->value('email');

        if ($email === null) {
            return;
        }

        Notification::route('mail', $email)->notify(new AppointmentRescheduledNotification($event->appointment));
    }
}
