<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Days of the week stored in `seller_availability.day_of_week`.
 *
 * The column follows the ISO-8601 convention where Monday is 1 and Sunday is 7.
 */
enum WeekDay: int
{
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;
    case Sunday = 7;

    public function label(): string
    {
        return match ($this) {
            self::Monday => 'Monday',
            self::Tuesday => 'Tuesday',
            self::Wednesday => 'Wednesday',
            self::Thursday => 'Thursday',
            self::Friday => 'Friday',
            self::Saturday => 'Saturday',
            self::Sunday => 'Sunday',
        };
    }

    /**
     * Resolve a day from a 1-based index, as stored in the database.
     */
    public static function fromIndex(int $index): self
    {
        return self::from($index);
    }
}
