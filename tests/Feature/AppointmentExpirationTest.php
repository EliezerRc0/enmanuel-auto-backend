<?php

namespace Tests\Feature;

use App\Actions\Appointments\ExpirePendingAppointmentsAction;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\SellerAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppointmentExpirationTest extends TestCase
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

    private function makeStale(Appointment $appointment): Appointment
    {
        DB::table('appointments')
            ->where('id', $appointment->id)
            ->update(['created_at' => now()->subMinutes(config('appointments.pending_ttl_minutes') + 60)]);

        return $appointment->fresh();
    }

    public function test_a_pending_request_older_than_the_window_expires(): void
    {
        $seller = $this->seller();
        $appointment = $this->makeStale($this->appointment($seller));

        $this->artisan('appointments:expire-pending')->assertSuccessful();

        $appointment->refresh();
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->status);
        $this->assertSame('expired', $appointment->cancellation_reason);
        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $appointment->id,
            'previous_status' => 'pending',
            'new_status' => 'cancelled',
            'changed_by_user_id' => null,
        ]);
    }

    public function test_a_pending_request_whose_start_already_passed_expires(): void
    {
        $seller = $this->seller();
        $start = CarbonImmutable::now(self::ZONE)->subHours(2);
        $appointment = Appointment::factory()->create([
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'start_at' => $start->setTimezone('UTC'),
            'end_at' => $start->setTimezone('UTC')->addHour(),
            'status' => 'pending',
        ]);

        $this->assertSame(1, app(ExpirePendingAppointmentsAction::class)->execute());
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->fresh()->status);
    }

    public function test_a_confirmed_appointment_does_not_expire(): void
    {
        $seller = $this->seller();
        $appointment = $this->makeStale($this->appointment($seller, '09:00', 'confirmed'));

        $this->assertSame(0, app(ExpirePendingAppointmentsAction::class)->execute());
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
    }

    public function test_the_expiration_is_idempotent(): void
    {
        $seller = $this->seller();
        $this->makeStale($this->appointment($seller));

        $this->assertSame(1, app(ExpirePendingAppointmentsAction::class)->execute());
        $this->assertSame(0, app(ExpirePendingAppointmentsAction::class)->execute());
        $this->assertDatabaseCount('appointment_status_history', 1);
    }

    public function test_the_slot_of_an_expired_request_is_offered_again(): void
    {
        $seller = $this->seller();
        $this->makeStale($this->appointment($seller, '09:00'));
        $date = $this->date()->format('Y-m-d');

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonCount(2, 'data.days.0.slots');

        app(ExpirePendingAppointmentsAction::class)->execute();

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonCount(3, 'data.days.0.slots');
    }

    public function test_a_booking_expires_the_stale_request_that_blocks_its_slot(): void
    {
        $seller = $this->seller();
        $stale = $this->makeStale($this->appointment($seller, '09:00'));

        $this->postJson('/api/v1/appointments', [
            'seller_id' => $seller->id,
            'appointment_type' => 'general_consultation',
            'start_at' => $this->instant('09:00')->toIso8601String(),
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => 'ana@example.test',
        ])->assertCreated();

        $this->assertSame(AppointmentStatus::Cancelled, $stale->fresh()->status);
        $this->assertDatabaseCount('appointments', 2);
    }
}
