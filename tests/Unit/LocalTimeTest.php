<?php

namespace Tests\Unit;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class LocalTimeTest extends TestCase
{
    private const ZONE = 'America/New_York';

    /**
     * Find the next transition of the zone, either forward or backward.
     */
    private function nextTransition(bool $forward): CarbonImmutable
    {
        $timezone = new DateTimeZone(self::ZONE);
        $from = CarbonImmutable::now('UTC')->getTimestamp();
        $transitions = $timezone->getTransitions($from, $from + 400 * 86400);

        for ($index = 1, $count = count($transitions); $index < $count; $index++) {
            $increases = $transitions[$index]['offset'] > $transitions[$index - 1]['offset'];

            if ($increases === $forward) {
                return CarbonImmutable::createFromTimestampUTC($transitions[$index]['ts']);
            }
        }

        $this->fail('The timezone has no matching transition in the next 400 days.');
    }

    public function test_a_regular_local_time_is_converted_to_utc(): void
    {
        $instant = LocalTime::toUtc(new DateTimeZone(self::ZONE), '2027-06-15 09:00:00');

        $this->assertNotNull($instant);
        $this->assertSame('13:00:00', $instant->format('H:i:s'));
        $this->assertSame('UTC', $instant->getTimezone()->getName());
    }

    public function test_a_local_time_that_does_not_exist_is_not_resolved(): void
    {
        $springForward = $this->nextTransition(true)->setTimezone(new DateTimeZone(self::ZONE));
        $missing = $springForward->format('Y-m-d').' 02:30:00';

        $this->assertNull(LocalTime::toUtc(new DateTimeZone(self::ZONE), $missing));
    }

    public function test_a_local_time_that_happens_twice_is_not_resolved(): void
    {
        $fallBack = $this->nextTransition(false)->setTimezone(new DateTimeZone(self::ZONE));
        $ambiguous = $fallBack->format('Y-m-d').' 01:30:00';

        $this->assertNull(LocalTime::toUtc(new DateTimeZone(self::ZONE), $ambiguous));
    }

    public function test_the_local_times_around_a_transition_are_resolved(): void
    {
        $springForward = $this->nextTransition(true)->setTimezone(new DateTimeZone(self::ZONE));
        $date = $springForward->format('Y-m-d');

        $this->assertNotNull(LocalTime::toUtc(new DateTimeZone(self::ZONE), $date.' 01:30:00'));
        $this->assertNotNull(LocalTime::toUtc(new DateTimeZone(self::ZONE), $date.' 03:30:00'));
    }
}
