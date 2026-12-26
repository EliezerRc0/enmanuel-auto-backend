<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewLeadNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Lead $lead) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->lead->loadMissing(['customer', 'vehicle']);
        $customer = $this->lead->customer;

        return (new MailMessage)
            ->subject('New lead from '.trim($customer->first_name.' '.$customer->last_name))
            ->line('A new lead was submitted through the website.')
            ->line('Vehicle: '.($this->lead->vehicle?->slug ?? 'not specified'))
            ->line('Source: '.$this->lead->source->value);
    }
}
