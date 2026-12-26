<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query for the sellers that can receive public traffic.
 *
 * A seller is public when the profile, the user account and the dealership are
 * active, so that a lead or an appointment is never created for a seller that
 * cannot attend it.
 */
final class PublicSeller
{
    /**
     * @return Builder<Seller>
     */
    public static function query(): Builder
    {
        return Seller::query()
            ->where('is_active', true)
            ->whereHas('user', fn (Builder $users) => $users->where('is_active', true))
            ->whereHas('dealership', fn (Builder $dealerships) => $dealerships->where('is_active', true));
    }

    /**
     * @return Builder<Seller>
     */
    public static function withDealership(): Builder
    {
        return self::query()->with('dealership');
    }

    public static function bySlug(string $slug): Seller
    {
        return self::withDealership()->where('slug', $slug)->firstOrFail();
    }

    public static function idForSlug(mixed $slug): ?string
    {
        if (! is_string($slug) || $slug === '' || strlen($slug) > 255) {
            return null;
        }

        return self::query()->where('slug', $slug)->value('id');
    }

    /**
     * Resolve the timezone of the dealership of a seller.
     *
     * The relation is reused when it is already loaded, so the common path does
     * not run an extra query and never triggers a lazy load.
     */
    public static function timezoneOf(Seller $seller): string
    {
        $dealership = $seller->relationLoaded('dealership')
            ? $seller->dealership
            : $seller->dealership()->firstOrFail();

        return $dealership->timezone;
    }
}
