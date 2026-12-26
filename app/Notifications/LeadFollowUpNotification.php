<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LeadFollowUpNotification extends Notification implements ShouldQueue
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
        $this->lead->loadMissing('customer');
        $customer = $this->lead->customer;

        return (new MailMessage)
            ->subject('Commercial follow up due')
            ->line('The follow up of '.trim($customer->first_name.' '.$customer->last_name).' is due.')
            ->line('Scheduled for: '.$this->lead->next_follow_up_at?->toIso8601String());
    }
}
