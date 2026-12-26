<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\SellerAvailabilityException;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const ZONE = 'America/New_York';

    /**
     * A local date a few days ahead, used so that every slot is in the future.
     */
    private function date(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->addDays(3)->startOfDay();
    }

    private function instant(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$time, self::ZONE)->setTimezone('UTC');
    }

    /**
     * @param  list<array<string, mixed>>  $intervals
     */
    private function seller(array $intervals = [['start_time' => '09:00', 'end_time' => '12:00', 'slot_duration_minutes' => 60]]): Seller
    {
        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);

        foreach ($intervals as $interval) {
            SellerAvailability::create(array_merge([
                'seller_id' => $seller->id,
                'day_of_week' => $this->date()->dayOfWeekIso,
                'is_active' => true,
            ], $interval));
        }

        return $seller;
    }

    public function test_the_slots_of_the_day_are_returned_in_the_dealership_timezone(): void
    {
        $seller = $this->seller();
        $date = $this->date()->format('Y-m-d');

        $response = $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonPath('data.timezone', self::ZONE)
            ->assertJsonPath('data.days.0.date', $date);

        $slots = $response->json('data.days.0.slots');
        $this->assertCount(3, $slots);
        $this->assertSame($this->instant($date, '09:00')->toIso8601String(), $slots[0]['start_at']);
        $this->assertSame($this->instant($date, '10:00')->toIso8601String(), $slots[0]['end_at']);
        $this->assertStringStartsWith($date.'T09:00:00', $slots[0]['local_start']);
    }

    public function test_the_availability_does_not_expose_other_appointments(): void
    {
        $seller = $this->seller();
        $date = $this->date()->format('Y-m-d');

        Appointment::factory()->create([
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'start_at' => $this->instant($date, '09:00'),
            'end_at' => $this->instant($date, '10:00'),
            'status' => 'pending',
            'customer_notes' => 'Private note',
        ]);

        $response = $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)->assertOk();

        $slots = $response->json('data.days.0.slots');
        $this->assertCount(2, $slots);
        $response->assertJsonMissingPath('data.days.0.slots.0.id')
            ->assertJsonMissingPath('data.days.0.slots.0.customer_notes')
            ->assertJsonMissingPath('data.days.0.slots.0.customer_id')
            ->assertJsonMissingPath('data.days.0.slots.0.status');
    }

    public function test_several_intervals_of_the_same_day_are_combined(): void
    {
        $seller = $this->seller([
            ['start_time' => '09:00', 'end_time' => '12:00', 'slot_duration_minutes' => 60],
            ['start_time' => '13:00', 'end_time' => '18:00', 'slot_duration_minutes' => 60],
        ]);
        $date = $this->date()->format('Y-m-d');

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonCount(8, 'data.days.0.slots');
    }

    public function test_an_exception_removes_the_slots_it_covers(): void
    {
        $seller = $this->seller();
        $date = $this->date()->format('Y-m-d');

        SellerAvailabilityException::create([
            'seller_id' => $seller->id,
            'start_at' => $this->instant($date, '10:00'),
            'end_at' => $this->instant($date, '11:00'),
            'reason' => 'Meeting',
        ]);

        $response = $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)->assertOk();

        $this->assertCount(2, $response->json('data.days.0.slots'));
        $this->assertSame(
            [$this->instant($date, '09:00')->toIso8601String(), $this->instant($date, '11:00')->toIso8601String()],
            array_column($response->json('data.days.0.slots'), 'start_at'),
        );
    }

    public function test_an_inactive_interval_does_not_offer_slots(): void
    {
        $seller = $this->seller([['start_time' => '09:00', 'end_time' => '12:00', 'slot_duration_minutes' => 60, 'is_active' => false]]);
        $date = $this->date()->format('Y-m-d');

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonCount(0, 'data.days.0.slots');
    }

    public function test_several_days_can_be_requested(): void
    {
        $seller = $this->seller();
        $date = $this->date()->format('Y-m-d');

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date.'&days=3')
            ->assertOk()
            ->assertJsonCount(3, 'data.days')
            ->assertJsonPath('data.days.0.date', $date)
            ->assertJsonCount(0, 'data.days.1.slots');
    }

    public function test_a_day_without_intervals_offers_no_slots(): void
    {
        $seller = $this->seller();
        $date = $this->date()->addDay()->format('Y-m-d');

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$date)
            ->assertOk()
            ->assertJsonCount(0, 'data.days.0.slots');
    }

    public function test_an_inactive_seller_is_not_found(): void
    {
        $seller = $this->seller();
        $seller->update(['is_active' => false]);

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability')->assertNotFound();
    }

    public function test_the_request_is_validated(): void
    {
        $seller = $this->seller();

        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date=15-12-2026')
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?days=30')
            ->assertStatus(422)->assertJsonValidationErrors('days');
    }

    public function test_the_slots_that_do_not_exist_when_the_clock_moves_forward_are_not_offered(): void
    {
        $timezone = new DateTimeZone(self::ZONE);
        $from = CarbonImmutable::now('UTC')->getTimestamp();
        $transitions = $timezone->getTransitions($from, $from + 400 * 86400);
        $springForward = null;

        for ($index = 1, $count = count($transitions); $index < $count; $index++) {
            if ($transitions[$index]['offset'] > $transitions[$index - 1]['offset']) {
                $springForward = CarbonImmutable::createFromTimestampUTC($transitions[$index]['ts'])->setTimezone($timezone)->startOfDay();
                break;
            }
        }

        $this->assertNotNull($springForward, 'The timezone has no forward transition in the next 400 days.');

        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $springForward->dayOfWeekIso,
            'start_time' => '01:00',
            'end_time' => '04:00',
            'slot_duration_minutes' => 30,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$springForward->format('Y-m-d'))
            ->assertOk();

        $slots = $response->json('data.days.0.slots');
        $this->assertCount(4, $slots);

        foreach ($slots as $slot) {
            $this->assertNotSame(2, CarbonImmutable::parse($slot['local_start'])->hour);
        }
    }

    public function test_the_slots_that_happen_twice_when_the_clock_moves_back_are_not_offered(): void
    {
        $timezone = new DateTimeZone(self::ZONE);
        $from = CarbonImmutable::now('UTC')->getTimestamp();
        $transitions = $timezone->getTransitions($from, $from + 400 * 86400);
        $fallBack = null;

        for ($index = 1, $count = count($transitions); $index < $count; $index++) {
            if ($transitions[$index]['offset'] < $transitions[$index - 1]['offset']) {
                $fallBack = CarbonImmutable::createFromTimestampUTC($transitions[$index]['ts'])->setTimezone($timezone)->startOfDay();
                break;
            }
        }

        $this->assertNotNull($fallBack, 'The timezone has no backward transition in the next 400 days.');

        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $fallBack->dayOfWeekIso,
            'start_time' => '00:30',
            'end_time' => '03:00',
            'slot_duration_minutes' => 30,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/sellers/'.$seller->slug.'/availability?date='.$fallBack->format('Y-m-d'))
            ->assertOk();

        $slots = $response->json('data.days.0.slots');
        $this->assertCount(3, $slots);

        foreach ($slots as $slot) {
            $this->assertNotSame(1, CarbonImmutable::parse($slot['local_start'])->hour);
        }
    }
}
