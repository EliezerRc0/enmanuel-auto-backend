<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\Messaging\WhatsAppGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * WhatsApp Cloud API of Meta.
 */
final class WhatsAppCloudGateway implements WhatsAppGateway
{
    public function __construct(
        private readonly string $token,
        private readonly string $phoneNumberId,
        private readonly string $version,
        private readonly string $language,
    ) {}

    public static function isConfigured(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_number_id'));
    }

    public function sendTemplate(string $recipient, string $template, array $parameters): void
    {
        Http::withToken($this->token)
            ->timeout(15)
            ->post("https://graph.facebook.com/{$this->version}/{$this->phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipient,
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => $this->language],
                    'components' => [[
                        'type' => 'body',
                        // A value cannot be empty or contain line breaks.
                        'parameters' => array_map(fn (string $name, string $value): array => [
                            'type' => 'text',
                            'parameter_name' => $name,
                            'text' => Str::squish($value) ?: '-',
                        ], array_keys($parameters), $parameters),
                    ]],
                ],
            ])
            ->throw();
    }
}
