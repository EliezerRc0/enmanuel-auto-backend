<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewAppointmentRequestNotification extends Notification implements ShouldQueue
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
        $this->appointment->loadMissing('customer');
        $customer = $this->appointment->customer;

        return (new MailMessage)
            ->subject('New appointment request')
            ->line(trim($customer->first_name.' '.$customer->last_name).' requested an appointment.')
            ->line('Type: '.$this->appointment->appointment_type->value)
            ->line('Starts at: '.$this->appointment->start_at->toIso8601String());
    }
}
