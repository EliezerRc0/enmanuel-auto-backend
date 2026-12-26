<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Vehicle;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Builds the filtered and sorted vehicle query shared by the public catalog
 * and the administrative inventory listing.
 *
 * Only the filters that are present in the whitelist are applied, and every
 * comparison runs against the database so that the full inventory is never
 * loaded into memory.
 */
final class VehicleCatalogQuery
{
    public const SORTS = [
        'price_asc',
        'price_desc',
        'year_asc',
        'year_desc',
        'mileage_asc',
        'newest',
        'oldest',
    ];

    public const PER_PAGE_DEFAULT = 12;

    public const PER_PAGE_MAX = 60;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        private readonly array $filters = [],
        private readonly bool $onlyPublished = true,
    ) {}

    public function build(): Builder
    {
        $query = Vehicle::query()->with([
            'vehicleModel.brand',
            'trim',
            'images' => fn ($images) => $images->orderBy('display_order')->orderBy('id'),
            'features',
            'seller',
            'dealership',
        ]);

        if ($this->onlyPublished) {
            $query->published();
        }

        $this->applyFilters($query);

        return $this->applySort($query);
    }

    public function paginate(int $perPage): LengthAwarePaginator
    {
        return $this->build()->paginate(max(1, min($perPage, self::PER_PAGE_MAX)));
    }

    private function applyFilters(Builder $query): void
    {
        $filters = $this->filters;

        if (($brand = $this->string($filters, 'brand')) !== null) {
            $query->whereHas('vehicleModel', fn (Builder $models) => $models->whereHas(
                'brand',
                fn (Builder $brands) => $brands->whereRaw('LOWER(brands.name) = ?', [Str::lower($brand)])
            ));
        }

        if (($model = $this->string($filters, 'model')) !== null) {
            $query->whereHas('vehicleModel', fn (Builder $models) => $models->whereRaw(
                'LOWER(vehicle_models.name) = ?',
                [Str::lower($model)]
            ));
        }

        if (($trim = $this->string($filters, 'trim')) !== null) {
            $query->whereHas('trim', fn (Builder $trims) => $trims->whereRaw(
                'LOWER(vehicle_trims.name) = ?',
                [Str::lower($trim)]
            ));
        }

        if (isset($filters['year']) && $filters['year'] !== null) {
            $query->where('year', (int) $filters['year']);
        }

        if (isset($filters['min_year']) && $filters['min_year'] !== null) {
            $query->where('year', '>=', (int) $filters['min_year']);
        }

        if (isset($filters['max_year']) && $filters['max_year'] !== null) {
            $query->where('year', '<=', (int) $filters['max_year']);
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== null) {
            $query->where('price', '>=', (float) $filters['min_price']);
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== null) {
            $query->where('price', '<=', (float) $filters['max_price']);
        }

        if (isset($filters['max_mileage']) && $filters['max_mileage'] !== null) {
            $query->where('mileage', '<=', (int) $filters['max_mileage']);
        }

        foreach (['condition', 'body_type', 'fuel_type', 'drivetrain'] as $column) {
            $value = $this->string($filters, $column);

            if ($value !== null) {
                $query->where($column, $value);
            }
        }

        if (($transmission = $this->string($filters, 'transmission')) !== null) {
            $query->whereRaw('LOWER(vehicles.transmission) = ?', [Str::lower($transmission)]);
        }

        if (($color = $this->string($filters, 'exterior_color')) !== null) {
            $query->whereRaw('LOWER(vehicles.exterior_color) = ?', [Str::lower($color)]);
        }

        if (($seller = $this->string($filters, 'seller')) !== null) {
            $query->whereHas('seller', fn (Builder $sellers) => $sellers->where('slug', $seller));
        }

        if (array_key_exists('featured', $filters) && $filters['featured'] !== null) {
            $query->where('is_featured', (bool) $filters['featured']);
        }

        // The filters below are only accepted by the administrative listing.
        if (($status = $this->string($filters, 'status')) !== null) {
            $query->where('status', $status);
        }

        if (($sellerId = $this->string($filters, 'seller_id')) !== null) {
            $query->where('seller_id', $sellerId);
        }

        if (array_key_exists('is_published', $filters) && $filters['is_published'] !== null) {
            $query->where('is_published', (bool) $filters['is_published']);
        }

        if (($search = $this->string($filters, 'search')) !== null) {
            $term = '%'.Str::lower($search).'%';

            $query->where(function (Builder $vehicles) use ($term): void {
                $vehicles->whereRaw('LOWER(vehicles.description) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(vehicles.vin) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(vehicles.stock_number) LIKE ?', [$term])
                    ->orWhereHas('vehicleModel', fn (Builder $models) => $models->whereRaw(
                        'LOWER(vehicle_models.name) LIKE ?',
                        [$term]
                    )->orWhereHas('brand', fn (Builder $brands) => $brands->whereRaw(
                        'LOWER(brands.name) LIKE ?',
                        [$term]
                    )));
            });
        }
    }

    private function applySort(Builder $query): Builder
    {
        $sort = $this->string($this->filters, 'sort') ?? 'newest';

        if (! in_array($sort, self::SORTS, true)) {
            $sort = 'newest';
        }

        match ($sort) {
            'price_asc' => $query->orderBy('vehicles.price'),
            'price_desc' => $query->orderByDesc('vehicles.price'),
            'year_asc' => $query->orderBy('vehicles.year'),
            'year_desc' => $query->orderByDesc('vehicles.year'),
            'mileage_asc' => $query->orderBy('vehicles.mileage'),
            'oldest' => $query->orderByRaw('COALESCE(vehicles.published_at, vehicles.created_at) ASC'),
            default => $query->orderByRaw('COALESCE(vehicles.published_at, vehicles.created_at) DESC'),
        };

        return $query->orderBy('vehicles.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function string(array $filters, string $key): ?string
    {
        $value = $filters[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
