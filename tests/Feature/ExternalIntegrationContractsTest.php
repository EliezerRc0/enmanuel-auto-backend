<?php

namespace Tests\Feature;

use App\Contracts\Calendar\CalendarProvider;
use App\Contracts\Messaging\WhatsAppGateway;
use App\Models\Appointment;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Notifications\NewAppointmentRequestNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The repository ships the contracts of the external integrations without an
 * implementation. Nothing may report a delivery or a synchronization that did
 * not happen.
 */
class ExternalIntegrationContractsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_calendar_provider_is_not_configured(): void
    {
        $this->expectException(BindingResolutionException::class);

        app(CalendarProvider::class);
    }

    public function test_the_whatsapp_gateway_is_not_configured(): void
    {
        $this->expectException(BindingResolutionException::class);

        app(WhatsAppGateway::class);
    }

    public function test_a_booking_does_not_report_an_external_synchronization(): void
    {
        Notification::fake();

        $dealership = Dealership::factory()->create(['timezone' => 'America/New_York']);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $date = CarbonImmutable::now('America/New_York')->addDays(3)->startOfDay();

        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $date->dayOfWeekIso,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'slot_duration_minutes' => 60,
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/appointments', [
            'seller_id' => $seller->id,
            'appointment_type' => 'general_consultation',
            'start_at' => CarbonImmutable::parse($date->format('Y-m-d').' 09:00', 'America/New_York')
                ->setTimezone('UTC')->toIso8601String(),
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => 'ana@example.test',
        ])->assertCreated();

        $appointment = Appointment::firstOrFail();

        $this->assertNull($appointment->external_calendar_event_id);
        Notification::assertCount(1);
        Notification::assertSentTo($seller->user, NewAppointmentRequestNotification::class);
    }
}
