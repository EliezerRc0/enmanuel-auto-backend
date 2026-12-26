<?php

declare(strict_types=1);

namespace App\Contracts\Messaging;

/**
 * Contract for a WhatsApp Business gateway.
 *
 * No implementation is bundled with the repository because the platform
 * requires a verified business account and real credentials. Bind a concrete
 * implementation to this contract to deliver the messages produced by the
 * application. Without a binding, no message is sent and nothing reports a
 * delivery that did not happen.
 */
interface WhatsAppGateway
{
    /**
     * Deliver a plain text message to a phone number in E.164 format.
     */
    public function sendText(string $recipient, string $message): void;
}
