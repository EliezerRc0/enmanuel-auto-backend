<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Contracts\Messaging\WhatsAppGateway;
use App\Notifications\NewAppointmentRequestNotification;

final class WhatsAppChannel
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function send(object $notifiable, NewAppointmentRequestNotification $notification): void
    {
        $recipient = self::recipientFor($notifiable);

        if ($recipient === null) {
            return;
        }

        $message = $notification->toWhatsApp($notifiable);

        $this->gateway->sendTemplate($recipient, $message['template'], $message['parameters']);
    }

    /**
     * The number that receives the messages of a user. Outside production, the
     * development number replaces it.
     */
    public static function recipientFor(object $notifiable): ?string
    {
        $developmentNumber = app()->isProduction() ? null : config('services.whatsapp.always_to');

        return $developmentNumber ?: $notifiable->routeNotificationFor('whatsApp');
    }
}
