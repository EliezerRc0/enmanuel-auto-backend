<?php

declare(strict_types=1);

namespace App\Support;

final class PhoneNumber
{
    /**
     * Normalize a phone number to E.164 form.
     *
     * The dealership operates in the United States, so a ten digit local number
     * is stored as `+1XXXXXXXXXX` and an eleven digit number starting with 1
     * keeps its country code. A number that already carries a `+` prefix keeps
     * it. Anything else is returned as digits only, which the request
     * validation rejects because it cannot be dialed unambiguously.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $trimmed = trim($phone);

        if ($trimmed === '') {
            return null;
        }

        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return $trimmed;
        }

        if ($hasPlus) {
            return '+'.$digits;
        }

        return match (strlen($digits)) {
            10 => '+1'.$digits,
            11 => str_starts_with($digits, '1') ? '+'.$digits : $digits,
            default => $digits,
        };
    }
}
