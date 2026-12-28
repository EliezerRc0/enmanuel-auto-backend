<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BrevoMailerTest extends TestCase
{
    public function test_the_mailer_sends_through_the_https_api(): void
    {
        config(['services.brevo.key' => 'test-key']);

        $this->assertSame('brevo+api://api.brevo.com', (string) Mail::mailer('brevo')->getSymfonyTransport());
    }
}
