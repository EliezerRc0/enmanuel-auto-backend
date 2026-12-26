<?php

declare(strict_types=1);

namespace App\Contracts\Messaging;

/**
 * Contract for a WhatsApp Business gateway.
 *
 * It is only bound when the credentials of the platform are configured.
 * Without a binding, no message is sent and nothing reports a delivery that
 * did not happen.
 */
interface WhatsAppGateway
{
    /**
     * Deliver an approved template to a phone number in E.164 format.
     *
     * WhatsApp only accepts free text as an answer to a recent message of the
     * recipient, so the messages that the application starts use a template.
     *
     * @param  array<string, string>  $parameters  Values of the named variables of the body.
     */
    public function sendTemplate(string $recipient, string $template, array $parameters): void;
}
