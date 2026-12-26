<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Appointment;
use App\Support\AppointmentStatusLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Appointment $appointment) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Your appointment is confirmed')
            ->line('Your appointment has been confirmed.')
            ->line('Type: '.$this->appointment->appointment_type->value)
            ->line('Starts at: '.$this->appointment->start_at->toIso8601String());

        if ($frontend = config('app.frontend_url')) {
            $message->action('View appointment', rtrim($frontend, '/').AppointmentStatusLink::path($this->appointment));
        }

        return $message;
    }
}
