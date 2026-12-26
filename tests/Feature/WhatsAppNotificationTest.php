<?php

namespace Tests\Feature;

use App\Events\AppointmentScheduled;
use App\Models\Appointment;
use App\Models\Seller;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function configure(): void
    {
        config([
            'services.whatsapp.token' => 'test-token',
            'services.whatsapp.phone_number_id' => '1234567890',
            'services.whatsapp.version' => 'v27.0',
            'services.whatsapp.language' => 'es',
            'services.whatsapp.always_to' => null,
            'services.whatsapp.templates.appointment_requested' => 'nueva_solicitud_cita',
        ]);
        (new AppServiceProvider($this->app))->register();
    }

    private function appointment(?string $whatsApp): Appointment
    {
        $seller = Seller::factory()->create(['whatsapp_number' => $whatsApp]);
        $seller->user->update(['phone' => null]);
        $appointment = Appointment::factory()->create(['seller_id' => $seller->id, 'dealership_id' => $seller->dealership_id]);
        $appointment->customer->update(['first_name' => 'Ana', 'last_name' => 'Perez', 'phone' => '+13055550134']);

        return $appointment;
    }

    public function test_an_appointment_request_sends_the_approved_template(): void
    {
        $this->configure();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]])]);

        event(new AppointmentScheduled($this->appointment('(305) 555-0123')));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $parameters = collect($request['template']['components'][0]['parameters'])->pluck('text', 'parameter_name');

            return $request->url() === 'https://graph.facebook.com/v27.0/1234567890/messages'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request['to'] === '+13055550123'
                && $request['template']['name'] === 'nueva_solicitud_cita'
                && $request['template']['language'] === ['code' => 'es']
                && $parameters->keys()->all() === ['cliente', 'telefono', 'tipo', 'fecha', 'vehiculo']
                && $parameters['cliente'] === 'Ana Perez'
                && $parameters['telefono'] === '+13055550134';
        });
    }

    public function test_the_development_number_replaces_the_real_one(): void
    {
        $this->configure();
        config(['services.whatsapp.always_to' => '+18095550100']);
        Http::fake();

        event(new AppointmentScheduled($this->appointment(null)));

        Http::assertSent(fn (Request $request): bool => $request['to'] === '+18095550100');
    }

    public function test_nothing_is_sent_without_credentials_or_without_a_valid_number(): void
    {
        config(['services.whatsapp.token' => null]);
        Http::fake();

        event(new AppointmentScheduled($this->appointment('+13055550123')));

        $this->configure();
        event(new AppointmentScheduled($this->appointment('ask me')));

        Http::assertNothingSent();
    }

    public function test_the_phone_of_the_account_is_used_when_there_is_no_seller_number(): void
    {
        $user = User::factory()->create(['phone' => '305-555-0199']);

        $this->assertSame('+13055550199', $user->routeNotificationForWhatsApp());
    }

    public function test_a_rejected_message_fails_so_that_the_queue_retries_it(): void
    {
        $this->configure();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template not found']], 404)]);

        $this->expectException(RequestException::class);

        event(new AppointmentScheduled($this->appointment('+13055550123')));
    }
}
