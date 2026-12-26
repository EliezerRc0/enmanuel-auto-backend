<?php

namespace App\Models;

use App\Enums\BodyType;
use App\Enums\Drivetrain;
use App\Enums\FuelType;
use App\Enums\VehicleCondition;
use App\Enums\VehicleStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'seller_id', 'dealership_id', 'vehicle_model_id', 'vehicle_trim_id', 'vin', 'stock_number',
        'year', 'price', 'msrp', 'currency', 'mileage', 'condition', 'body_type', 'exterior_color',
        'interior_color', 'transmission', 'fuel_type', 'drivetrain', 'engine', 'doors', 'seats',
        'description', 'status', 'slug', 'is_featured', 'is_published', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2', 'msrp' => 'decimal:2', 'is_featured' => 'boolean',
            'is_published' => 'boolean', 'published_at' => 'datetime', 'status' => VehicleStatus::class,
            'condition' => VehicleCondition::class, 'body_type' => BodyType::class,
            'fuel_type' => FuelType::class, 'drivetrain' => Drivetrain::class,
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function dealership(): BelongsTo
    {
        return $this->belongsTo(Dealership::class);
    }

    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class);
    }

    public function trim(): BelongsTo
    {
        return $this->belongsTo(VehicleTrim::class, 'vehicle_trim_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(VehicleImage::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(VehiclePriceHistory::class);
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(VehicleFeature::class, 'vehicle_feature_mappings');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class);
    }

    /**
     * Limit the query to the vehicles that may be shown in the public catalog.
     *
     * A vehicle is public when it is published and has not been sold.
     */
    #[Scope]
    protected function published(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where('status', '!=', VehicleStatus::Sold->value)
            ->whereNotNull('published_at');
    }
}
