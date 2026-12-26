<?php

declare(strict_types=1);

namespace App\Enums;

enum VehicleStatus: string
{
    case Draft = 'draft';
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Unavailable = 'unavailable';

    /**
     * Determine whether the vehicle may move to the given status.
     *
     * A sold vehicle is terminal: releasing it back to the market would break
     * the historical sale that references it.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Available, self::Unavailable],
            self::Available => [self::Reserved, self::Sold, self::Unavailable],
            self::Reserved => [self::Available, self::Sold, self::Unavailable],
            self::Sold => [],
            self::Unavailable => [self::Available, self::Draft],
        }, strict: true);
    }
}
