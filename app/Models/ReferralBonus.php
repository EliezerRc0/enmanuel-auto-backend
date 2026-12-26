<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommissionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CommissionStatus $status */
class ReferralBonus extends Model
{
    use HasUuids;

    protected $fillable = ['sale_id', 'amount', 'status'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'status' => CommissionStatus::class];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
