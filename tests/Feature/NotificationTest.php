<?php

namespace Tests\Feature;

use App\Events\AppointmentScheduled;
use App\Events\LeadCreated;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentConfirmedNotification;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\AppointmentRescheduledNotification;
use App\Notifications\LeadFollowUpNotification;
use App\Notifications\NewAppointmentRequestNotification;
use App\Notifications\NewLeadNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private const ZONE = 'America/New_York';

    private function date(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->addDays(3)->startOfDay();
    }

    private function instant(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date()->format('Y-m-d').' '.$time, self::ZONE)->setTimezone('UTC');
    }

    private function seller(): Seller
    {
        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);

        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $this->date()->dayOfWeekIso,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'slot_duration_minutes' => 60,
            'is_active' => true,
        ]);

        return $seller;
    }

    private function appointment(Seller $seller, string $time = '09:00', string $status = 'pending'): Appointment
    {
        $start = $this->instant($time);

        return Appointment::factory()->create([
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'start_at' => $start,
            'end_at' => $start->copy()->addHour(),
            'status' => $status,
        ]);
    }

    public function test_a_new_lead_notifies_the_seller(): void
    {
        Notification::fake();
        $seller = $this->seller();

        $this->postJson('/api/v1/leads', [
            'seller_id' => $seller->id,
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => 'ana@example.test',
        ])->assertCreated();

        Notification::assertSentToTimes($seller->user, NewLeadNotification::class, 1);
    }

    public function test_a_new_appointment_request_notifies_the_seller(): void
    {
        Notification::fake();
        $seller = $this->seller();

        $this->postJson('/api/v1/appointments', [
            'seller_id' => $seller->id,
            'appointment_type' => 'general_consultation',
            'start_at' => $this->instant('09:00')->toIso8601String(),
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => 'ana@example.test',
        ])->assertCreated();

        Notification::assertSentToTimes($seller->user, NewAppointmentRequestNotification::class, 1);
    }

    private function user(string $role, ?string $dealershipId = null, bool $isActive = true): User
    {
        return User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'dealership_id' => $dealershipId,
            'is_active' => $isActive,
        ]);
    }

    public function test_an_appointment_request_notifies_the_active_administrators_of_the_dealership(): void
    {
        Notification::fake();
        $seller = $this->seller();
        $admin = $this->user('admin', $seller->dealership_id);
        $others = [
            $this->user('admin', $seller->dealership_id, isActive: false),
            $this->user('admin', Dealership::factory()->create()->id),
            $this->user('super_admin'),
        ];

        event(new AppointmentScheduled($this->appointment($seller)));

        Notification::assertSentToTimes($admin, NewAppointmentRequestNotification::class, 1);
        Notification::assertSentToTimes($seller->user, NewAppointmentRequestNotification::class, 1);
        Notification::assertNothingSentTo($others);
    }

    public function test_an_appointment_request_notifies_the_super_administrators_when_nobody_manages_the_dealership(): void
    {
        Notification::fake();
        $superAdmin = $this->user('super_admin');

        event(new AppointmentScheduled($this->appointment($this->seller())));

        Notification::assertSentToTimes($superAdmin, NewAppointmentRequestNotification::class, 1);
    }

    public function test_the_appointment_request_email_has_what_is_needed_to_answer(): void
    {
        config(['app.frontend_url' => 'https://autos.example.test/']);
        $seller = $this->seller();
        $appointment = $this->appointment($seller);
        $appointment->customer->update(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test']);
        $appointment->update([
            'vehicle_id' => Vehicle::factory()->create(['seller_id' => $seller->id])->id,
            'customer_notes' => "First line\n\n[click](https://evil.example.test) <b>bold</b>",
        ]);

        $mail = (new NewAppointmentRequestNotification($appointment->fresh()))->toMail($seller->user);
        $html = (string) $mail->render();

        $this->assertSame('Nueva solicitud de cita: Ana Perez', $mail->subject);
        $this->assertSame([['ana@example.test', 'Ana Perez']], $mail->replyTo);
        $this->assertStringContainsString(', 9:00', $html);
        $this->assertStringContainsString('https://autos.example.test/admin/agenda/'.$appointment->id, $html);
        $this->assertStringContainsString('First line [click](https://evil.example.test) &lt;b&gt;bold&lt;/b&gt;', $html);
    }

    public function test_confirming_cancelling_and_rescheduling_notify_the_customer(): void
    {
        Notification::fake();
        $seller = $this->seller();
        $appointment = $this->appointment($seller);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/appointments/'.$appointment->id;

        $this->actingAs($actor)->patchJson($url.'/confirm')->assertOk();
        Notification::assertSentOnDemandTimes(AppointmentConfirmedNotification::class, 1);

        $this->actingAs($actor)->patchJson($url.'/reschedule', [
            'start_at' => $this->instant('11:00')->toIso8601String(),
        ])->assertOk();
        Notification::assertSentOnDemandTimes(AppointmentRescheduledNotification::class, 1);

        $this->actingAs($actor)->patchJson($url.'/cancel', ['cancellation_reason' => 'Customer request'])->assertOk();
        Notification::assertSentOnDemandTimes(AppointmentCancelledNotification::class, 1);
    }

    public function test_a_rolled_back_transaction_does_not_notify(): void
    {
        Notification::fake();
        $lead = Lead::factory()->create();

        try {
            DB::transaction(function () use ($lead): void {
                event(new LeadCreated($lead));

                throw new RuntimeException('The transaction fails.');
            });
        } catch (RuntimeException) {
            // The rollback is the point of the test.
        }

        Notification::assertNothingSent();
    }

    public function test_the_reminder_command_notifies_a_confirmed_appointment_once(): void
    {
        Notification::fake();
        $seller = $this->seller();
        $customer = Customer::factory()->create(['email' => 'ana@example.test']);

        Appointment::factory()->create([
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'customer_id' => $customer->id,
            'status' => 'confirmed',
            'start_at' => now()->addHours(2),
            'end_at' => now()->addHours(3),
        ]);
        Appointment::factory()->create([
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'customer_id' => $customer->id,
            'status' => 'pending',
            'start_at' => now()->addHours(4),
            'end_at' => now()->addHours(5),
        ]);

        $this->artisan('appointments:send-reminders')->assertSuccessful();
        Notification::assertSentOnDemandTimes(AppointmentReminderNotification::class, 1);

        $this->artisan('appointments:send-reminders')->assertSuccessful();
        Notification::assertSentOnDemandTimes(AppointmentReminderNotification::class, 1);
    }

    public function test_the_follow_up_command_notifies_the_seller_once(): void
    {
        Notification::fake();
        $seller = $this->seller();

        Lead::factory()->create([
            'seller_id' => $seller->id,
            'status' => 'contacted',
            'next_follow_up_at' => now()->subHour(),
        ]);
        Lead::factory()->create([
            'seller_id' => $seller->id,
            'status' => 'won',
            'next_follow_up_at' => now()->subHour(),
        ]);

        $this->artisan('leads:send-follow-ups')->assertSuccessful();
        Notification::assertSentToTimes($seller->user, LeadFollowUpNotification::class, 1);

        $this->artisan('leads:send-follow-ups')->assertSuccessful();
        Notification::assertSentToTimes($seller->user, LeadFollowUpNotification::class, 1);
    }
}
