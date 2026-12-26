<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Slug
{
    /**
     * Build a unique, URL friendly slug for the given table and column.
     *
     * The candidate is generated from the base text and, when it is already
     * taken, a numeric suffix is appended. Rows that were soft deleted are
     * included in the lookup because the unique index of the column still
     * covers them. The uniqueness of the column remains enforced by the
     * database, so callers must still handle a conflict when two requests
     * race for the same slug.
     */
    public static function uniqueFor(string $table, string $column, string $base, ?string $ignoreId = null): string
    {
        $candidate = Str::slug($base);

        if ($candidate === '') {
            $candidate = 'item';
        }

        $suffix = 1;

        while (self::exists($table, $column, $candidate, $ignoreId)) {
            $suffix++;
            $candidate = Str::slug($base).'-'.$suffix;
        }

        return $candidate;
    }

    private static function exists(string $table, string $column, string $candidate, ?string $ignoreId): bool
    {
        $query = DB::table($table)->where($column, $candidate);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    /**
     * Normalize a VIN to upper case without separators.
     */
    public static function vin(?string $vin): ?string
    {
        if ($vin === null) {
            return null;
        }

        $normalized = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $vin) ?? '');

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Normalize a stock number by trimming and upper casing it.
     */
    public static function stockNumber(?string $stockNumber): ?string
    {
        if ($stockNumber === null) {
            return null;
        }

        $normalized = Str::upper(trim($stockNumber));

        return $normalized === '' ? null : $normalized;
    }
}
