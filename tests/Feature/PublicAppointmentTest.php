<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\LeadStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicAppointmentTest extends TestCase
{
    public function test_a_visitor_can_request_an_appointment_using_the_public_slug(): void
    {
        $seller = $this->seller();
        $payload = $this->payload($seller, ['seller_slug' => $seller->slug]);
        unset($payload['seller_id']);

        $this->postJson('/api/v1/appointments', $payload)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseHas('appointments', ['seller_id' => $seller->id]);
    }

    use RefreshDatabase;

    private const ZONE = 'America/New_York';

    private function date(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->addDays(3)->startOfDay();
    }

    private function instant(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$time, self::ZONE)->setTimezone('UTC');
    }

    private function seller(string $startTime = '09:00', string $endTime = '12:00'): Seller
    {
        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);

        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $this->date()->dayOfWeekIso,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'slot_duration_minutes' => 60,
            'is_active' => true,
        ]);

        return $seller;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Seller $seller, array $overrides = []): array
    {
        return array_merge([
            'seller_id' => $seller->id,
            'appointment_type' => 'general_consultation',
            'start_at' => $this->instant($this->date()->format('Y-m-d'), '09:00')->toIso8601String(),
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => 'ana@example.test',
            'phone' => '(305) 555-0134',
        ], $overrides);
    }

    public function test_a_visitor_books_an_available_slot(): void
    {
        $seller = $this->seller();
        $date = $this->date()->format('Y-m-d');

        $response = $this->postJson('/api/v1/appointments', $this->payload($seller, [
            'customer_notes' => 'I arrive at nine.',
        ]))->assertCreated();

        $appointment = Appointment::findOrFail($response->json('data.id'));

        $this->assertSame(AppointmentStatus::Pending, $appointment->status);
        $this->assertSame($this->instant($date, '09:00')->toIso8601String(), $appointment->start_at->toIso8601String());
        $this->assertSame($this->instant($date, '10:00')->toIso8601String(), $appointment->end_at->toIso8601String());
        $this->assertSame($seller->dealership_id, $appointment->dealership_id);
        $this->assertSame('I arrive at nine.', $appointment->customer_notes);
        $this->assertNull($appointment->confirmed_at);
        $this->assertSame('+13055550134', $appointment->customer->phone);
        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $appointment->id,
            'previous_status' => null,
            'new_status' => 'pending',
            'changed_by_user_id' => null,
        ]);
    }

    public function test_the_public_response_does_not_expose_private_data(): void
    {
        $seller = $this->seller();

        $this->postJson('/api/v1/appointments', $this->payload($seller))
            ->assertCreated()
            ->assertJsonMissingPath('data.customer_id')
            ->assertJsonMissingPath('data.seller_id')
            ->assertJsonMissingPath('data.seller_notes')
            ->assertJsonMissingPath('data.customer_notes')
            ->assertJsonMissingPath('data.lead_id');
    }

    public function test_the_temporary_receipt_shows_the_actual_status_without_private_fields(): void
    {
        $seller = $this->seller();
        $receipt = $this->postJson('/api/v1/appointments', $this->payload($seller))->assertCreated();
        $id = $receipt->json('data.id');
        $query = parse_url($receipt->json('data.status_path'), PHP_URL_QUERY);
        $path = '/api/v1/appointments/'.$id.'/status';

        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'?'.$query.'&extra=1')->assertForbidden();
        $this->getJson($path.'?'.$query)->assertOk()->assertJsonPath('data.status', 'pending');

        Appointment::findOrFail($id)->update(['status' => AppointmentStatus::Confirmed]);
        $this->getJson($path.'?'.$query)->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonMissingPath('data.customer_id')
            ->assertJsonMissingPath('data.seller_notes');
    }

    public function test_a_slot_that_is_not_offered_cannot_be_booked(): void
    {
        $seller = $this->seller();
        $date = $this->date()->format('Y-m-d');

        $this->postJson('/api/v1/appointments', $this->payload($seller, [
            'start_at' => $this->instant($date, '09:30')->toIso8601String(),
        ]))->assertStatus(422)->assertJsonValidationErrors('start_at');

        $this->postJson('/api/v1/appointments', $this->payload($seller, [
            'start_at' => $this->instant($date, '12:00')->toIso8601String(),
        ]))->assertStatus(422)->assertJsonValidationErrors('start_at');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_a_slot_in_the_past_cannot_be_booked(): void
    {
        $seller = $this->seller();
        $past = CarbonImmutable::now(self::ZONE)->subDay();

        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $past->dayOfWeekIso,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'slot_duration_minutes' => 60,
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/appointments', $this->payload($seller, [
            'start_at' => $this->instant($past->format('Y-m-d'), '09:00')->toIso8601String(),
        ]))->assertStatus(422)->assertJsonValidationErrors('start_at');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_a_test_drive_requires_an_available_vehicle_of_the_seller(): void
    {
        $seller = $this->seller();
        $sold = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'sold']);
        $foreign = Vehicle::factory()->create(['status' => 'available']);
        $available = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);
        $payload = $this->payload($seller, ['appointment_type' => 'test_drive']);

        $this->postJson('/api/v1/appointments', $payload)
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->postJson('/api/v1/appointments', array_merge($payload, ['vehicle_id' => $sold->id]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->postJson('/api/v1/appointments', array_merge($payload, ['vehicle_id' => $foreign->id]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');

        $this->postJson('/api/v1/appointments', array_merge($payload, ['vehicle_id' => $available->id]))
            ->assertCreated();

        $this->assertSame($available->id, Appointment::firstOrFail()->vehicle_id);
    }

    public function test_an_unavailable_seller_cannot_be_booked(): void
    {
        $seller = $this->seller();
        $seller->update(['is_active' => false]);

        $this->postJson('/api/v1/appointments', $this->payload($seller))
            ->assertStatus(422)->assertJsonValidationErrors('seller_id');
    }

    public function test_a_lead_must_belong_to_the_customer_and_the_seller(): void
    {
        $seller = $this->seller();
        $customer = Customer::factory()->create(['email' => 'ana@example.test', 'phone' => null]);
        $own = Lead::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id, 'status' => 'new']);
        $foreign = Lead::factory()->create(['seller_id' => $seller->id, 'status' => 'new']);

        $this->postJson('/api/v1/appointments', $this->payload($seller, ['lead_id' => $foreign->id]))
            ->assertStatus(422)->assertJsonValidationErrors('lead_id');

        $this->postJson('/api/v1/appointments', $this->payload($seller, ['lead_id' => $own->id]))
            ->assertCreated();

        $this->assertSame(LeadStatus::AppointmentScheduled, $own->fresh()->status);
        $this->assertSame($own->id, Appointment::firstOrFail()->lead_id);
    }

    public function test_a_slot_that_was_already_taken_is_not_available(): void
    {
        $seller = $this->seller();

        $this->postJson('/api/v1/appointments', $this->payload($seller))->assertCreated();
        $this->postJson('/api/v1/appointments', $this->payload($seller))->assertConflict();

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_bookings_are_rate_limited(): void
    {
        $seller = $this->seller();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/appointments', $this->payload($seller, ['email' => "visitor{$attempt}@example.test"]));
        }

        $this->postJson('/api/v1/appointments', $this->payload($seller, ['email' => 'visitor5@example.test']))
            ->assertTooManyRequests();
    }

    public function test_postgresql_rejects_two_overlapping_appointments_of_the_same_seller(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The exclusion constraints are implemented in PostgreSQL.');
        }

        $seller = $this->seller();
        $customer = Customer::factory()->create();
        $start = $this->instant($this->date()->format('Y-m-d'), '09:00');

        Appointment::create([
            'customer_id' => $customer->id,
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'appointment_type' => 'general_consultation',
            'start_at' => $start,
            'end_at' => $start->copy()->addHour(),
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        Appointment::create([
            'customer_id' => $customer->id,
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'appointment_type' => 'general_consultation',
            'start_at' => $start->copy()->addMinutes(30),
            'end_at' => $start->copy()->addMinutes(90),
            'status' => 'pending',
        ]);
    }
}
