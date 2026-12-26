<?php

declare(strict_types=1);

namespace App\Enums;

enum CommissionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /**
     * Determine whether the commission may move to the given status.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Approved, self::Cancelled],
            self::Approved => [self::Paid, self::Cancelled],
            self::Paid, self::Cancelled => [],
        }, strict: true);
    }
}
