<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Enums\CommissionStatus;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateCommissionStatusAction
{
    /**
     * Move the commission of a sale to another status.
     *
     * @param  array<string, mixed>  $amounts  Optional commission and bonus amounts to store with the transition.
     */
    public function execute(Sale $sale, CommissionStatus $next, array $amounts = []): Sale
    {
        return DB::transaction(function () use ($sale, $next, $amounts): Sale {
            $locked = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
            $current = $locked->commission_status;

            if (! $current->canTransitionTo($next)) {
                throw ValidationException::withMessages([
                    'commission_status' => ["The commission cannot move from {$current->value} to {$next->value}."],
                ]);
            }

            $locked->fill($amounts);
            $locked->commission_status = $next;
            $locked->save();

            return $locked;
        });
    }
}
