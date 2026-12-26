<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends Model
{
    use HasFactory, HasUuids;

    /** @return HasOne<ReferralBonus, $this> */
    public function referralBonus(): HasOne
    {
        return $this->hasOne(ReferralBonus::class);
    }

    protected $fillable = ['vehicle_id', 'customer_id', 'seller_id', 'lead_id', 'final_sale_price', 'front_end_gross', 'back_end_gross', 'commission_amount', 'bonus_amount', 'payment_type', 'commission_status', 'sold_at', 'notes'];

    protected function casts(): array
    {
        return [
            'final_sale_price' => 'decimal:2', 'front_end_gross' => 'decimal:2', 'back_end_gross' => 'decimal:2',
            'commission_amount' => 'decimal:2', 'bonus_amount' => 'decimal:2', 'sold_at' => 'datetime',
            'payment_type' => PaymentType::class, 'commission_status' => CommissionStatus::class,
        ];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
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

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
