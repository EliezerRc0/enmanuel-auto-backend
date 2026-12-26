<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dealership extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = ['name', 'address', 'city', 'state', 'zip_code', 'phone', 'timezone', 'is_active', 'referrals_enabled'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'referrals_enabled' => 'boolean'];
    }

    /** @return HasMany<Seller, $this> */
    public function sellers(): HasMany
    {
        return $this->hasMany(Seller::class);
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
