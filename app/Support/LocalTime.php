<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Conversions between the wall clock time of a dealership and UTC.
 *
 * The recurring availability is expressed in local time, so a slot has to be
 * converted to an instant before it can be stored or compared. Two local times
 * cannot be converted unambiguously: the ones that do not exist because the
 * clock moves forward, and the ones that happen twice because the clock moves
 * back. Both are reported as unresolvable instead of being silently mapped to
 * an arbitrary instant.
 */
final class LocalTime
{
    /**
     * Convert a local wall time into a UTC instant.
     *
     * @param  string  $local  Local time in `Y-m-d H:i:s` format.
     * @return CarbonImmutable|null Null when the local time does not exist or is ambiguous.
     */
    public static function toUtc(DateTimeZone $timezone, string $local): ?CarbonImmutable
    {
        $instant = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $local, $timezone);

        if ($instant === false) {
            return null;
        }

        // Carbon and PHP normalize a local time that does not exist to another
        // hour, so the round trip detects the shift.
        if ($instant->format('Y-m-d H:i:s') !== $local) {
            return null;
        }

        if (self::isAmbiguous($timezone, $local)) {
            return null;
        }

        return $instant->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Determine whether a local time happens twice because of a clock change.
     *
     * The local time is compared as if it were UTC. When the offset decreases
     * at a transition, the local times between the new and the previous offset
     * are repeated.
     */
    private static function isAmbiguous(DateTimeZone $timezone, string $local): bool
    {
        $localEpoch = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $local, new DateTimeZone('UTC'));

        if ($localEpoch === false) {
            return false;
        }

        $timestamp = $localEpoch->getTimestamp();
        $transitions = $timezone->getTransitions($timestamp - 86400, $timestamp + 86400);

        if (! is_array($transitions) || count($transitions) < 2) {
            return false;
        }

        for ($index = 1, $count = count($transitions); $index < $count; $index++) {
            $previous = $transitions[$index - 1];
            $current = $transitions[$index];

            if ($current['offset'] >= $previous['offset']) {
                continue;
            }

            $repeatedFrom = $current['ts'] + $current['offset'];
            $repeatedUntil = $current['ts'] + $previous['offset'];

            if ($timestamp >= $repeatedFrom && $timestamp < $repeatedUntil) {
                return true;
            }
        }

        return false;
    }
}
