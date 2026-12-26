<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class EmailAddress
{
    /**
     * Normalize an email address for storage and comparison.
     *
     * Addresses are trimmed and lowercased so that duplicate detection does not
     * depend on the casing chosen by the prospect.
     */
    public static function normalize(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $normalized = Str::lower(trim($email));

        return $normalized === '' ? null : $normalized;
    }
}
