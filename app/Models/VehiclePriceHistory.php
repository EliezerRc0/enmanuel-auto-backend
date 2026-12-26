<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehiclePriceHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'vehicle_price_history';

    protected $fillable = ['vehicle_id', 'previous_price', 'new_price', 'changed_by_user_id', 'reason'];

    protected function casts(): array
    {
        return ['previous_price' => 'decimal:2', 'new_price' => 'decimal:2', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
