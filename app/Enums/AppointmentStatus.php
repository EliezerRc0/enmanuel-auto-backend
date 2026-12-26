<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Rescheduled = 'rescheduled';

    /**
     * Determine whether the appointment may move to the given status.
     *
     * A rescheduled appointment is live again: it keeps blocking its new slot
     * and can be confirmed, completed, cancelled or marked as a no show, and it
     * can be rescheduled once more.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled, self::Rescheduled],
            self::Confirmed => [self::Completed, self::Cancelled, self::Rescheduled, self::NoShow],
            self::Rescheduled => [self::Confirmed, self::Cancelled, self::Completed, self::NoShow, self::Rescheduled],
            self::Completed, self::Cancelled, self::NoShow => [],
        }, strict: true);
    }

    /**
     * Statuses that reserve the time slot of the seller and of the vehicle.
     *
     * The database exclusion constraints cover the same list.
     */
    public function blocksAvailability(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::Rescheduled], true);
    }
}
