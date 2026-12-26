<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAppointmentTest extends TestCase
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

    public function test_a_seller_only_sees_their_own_appointments(): void
    {
        $seller = $this->seller();
        $other = Seller::factory()->create();
        $own = $this->appointment($seller);
        $foreign = $this->appointment($other);
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->getJson('/api/v1/admin/appointments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);

        $this->actingAs($actor)->getJson('/api/v1/admin/appointments/'.$own->id)->assertOk();
        $this->actingAs($actor)->getJson('/api/v1/admin/appointments/'.$foreign->id)->assertNotFound();
        $this->actingAs($actor)->patchJson('/api/v1/admin/appointments/'.$foreign->id.'/confirm')->assertNotFound();
    }

    public function test_an_admin_sees_the_appointments_of_their_dealership(): void
    {
        $seller = $this->seller();
        $dealership = $seller->dealership;
        $admin = User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'admin'])->id,
            'dealership_id' => $dealership->id,
        ])->fresh();
        $this->appointment($seller);
        $this->appointment(Seller::factory()->create());

        $this->actingAs($admin)->getJson('/api/v1/admin/appointments')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_an_appointment_is_confirmed_and_the_history_is_recorded(): void
    {
        $seller = $this->seller();
        $appointment = $this->appointment($seller);

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/appointments/'.$appointment->id.'/confirm', ['seller_notes' => 'Confirmed by phone'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.seller_notes', 'Confirmed by phone')
            ->assertJsonCount(1, 'data.status_history');

        $appointment->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
        $this->assertNotNull($appointment->confirmed_at);
        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $appointment->id,
            'previous_status' => 'pending',
            'new_status' => 'confirmed',
            'changed_by_user_id' => $seller->user_id,
        ]);
    }

    public function test_an_appointment_is_cancelled_with_a_reason(): void
    {
        $seller = $this->seller();
        $appointment = $this->appointment($seller);
        $actor = $seller->user->fresh();
        $url = '/api/v1/admin/appointments/'.$appointment->id.'/cancel';

        $this->actingAs($actor)->patchJson($url)->assertStatus(422)->assertJsonValidationErrors('cancellation_reason');

        $this->actingAs($actor)->patchJson($url, ['cancellation_reason' => 'The customer asked to cancel'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'The customer asked to cancel');

        $this->assertSame(AppointmentStatus::Cancelled, $appointment->fresh()->status);
    }

    public function test_only_a_confirmed_appointment_can_be_completed_or_marked_as_a_no_show(): void
    {
        $seller = $this->seller();
        $pending = $this->appointment($seller, '09:00', 'pending');
        $confirmed = $this->appointment($seller, '10:00', 'confirmed');
        $actor = $seller->user->fresh();

        $this->actingAs($actor)->patchJson('/api/v1/admin/appointments/'.$pending->id.'/complete')
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->actingAs($actor)->patchJson('/api/v1/admin/appointments/'.$pending->id.'/no-show')
            ->assertStatus(422)->assertJsonValidationErrors('status');

        $this->actingAs($actor)->patchJson('/api/v1/admin/appointments/'.$confirmed->id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->actingAs($actor)->patchJson('/api/v1/admin/appointments/'.$confirmed->id.'/no-show')
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_an_appointment_is_rescheduled_and_the_previous_slot_is_released(): void
    {
        $seller = $this->seller();
        $appointment = $this->appointment($seller, '09:00', 'confirmed');
        $date = $this->date()->format('Y-m-d');

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/appointments/'.$appointment->id.'/reschedule', [
                'start_at' => $this->instant('11:00')->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rescheduled');

        $appointment->refresh();
        $this->assertSame($this->instant('11:00')->toIso8601String(), $appointment->start_at->toIso8601String());
        $this->assertSame($this->instant('12:00')->toIso8601String(), $appointment->end_at->toIso8601String());
        $this->assertNull($appointment->confirmed_at);

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonCount(2, 'data.days.0.slots');
    }

    public function test_an_appointment_cannot_be_rescheduled_to_a_taken_slot(): void
    {
        $seller = $this->seller();
        $appointment = $this->appointment($seller, '09:00');
        $this->appointment($seller, '10:00');

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/appointments/'.$appointment->id.'/reschedule', [
                'start_at' => $this->instant('10:00')->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('start_at');

        $this->assertSame($this->instant('09:00')->toIso8601String(), $appointment->fresh()->start_at->toIso8601String());
    }

    public function test_a_closed_appointment_cannot_change_its_status(): void
    {
        $seller = $this->seller();
        $appointment = $this->appointment($seller, '09:00', 'cancelled');

        $this->actingAs($seller->user->fresh())
            ->patchJson('/api/v1/admin/appointments/'.$appointment->id.'/confirm')
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_appointment_administration_requires_authentication(): void
    {
        $appointment = $this->appointment($this->seller());

        $this->getJson('/api/v1/admin/appointments')->assertUnauthorized();
        $this->getJson('/api/v1/admin/appointments/'.$appointment->id)->assertUnauthorized();
        $this->patchJson('/api/v1/admin/appointments/'.$appointment->id.'/confirm')->assertUnauthorized();
    }
}
