<?php

namespace App\Models;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = ['customer_id', 'seller_id', 'vehicle_id', 'source', 'status', 'message', 'estimated_budget', 'financing_interested', 'has_trade_in', 'notes', 'last_contact_at', 'next_follow_up_at'];

    protected function casts(): array
    {
        return ['estimated_budget' => 'decimal:2', 'financing_interested' => 'boolean', 'has_trade_in' => 'boolean', 'last_contact_at' => 'datetime', 'next_follow_up_at' => 'datetime', 'source' => LeadSource::class, 'status' => LeadStatus::class];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
