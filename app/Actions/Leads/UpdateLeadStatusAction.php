<?php

declare(strict_types=1);

namespace App\Actions\Leads;

use App\Enums\LeadStatus;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateLeadStatusAction
{
    /**
     * Move a lead to another status of its lifecycle.
     *
     * The `won` status is reserved for the sale registration, which also marks
     * the vehicle as sold and resolves the related appointments. Allowing it
     * here would inflate the lead conversion with leads that never became a
     * sale.
     */
    public function execute(Lead $lead, LeadStatus $next): Lead
    {
        if ($next === LeadStatus::Won) {
            throw ValidationException::withMessages([
                'status' => ['A lead is marked as won by registering a sale.'],
            ]);
        }

        return DB::transaction(function () use ($lead, $next): Lead {
            $locked = Lead::whereKey($lead->getKey())->lockForUpdate()->firstOrFail();
            $current = $locked->status;

            if (! $current->canTransitionTo($next)) {
                throw ValidationException::withMessages([
                    'status' => ["The lead cannot move from {$current->value} to {$next->value}."],
                ]);
            }

            $locked->status = $next;

            if ($next === LeadStatus::Contacted && $locked->last_contact_at === null) {
                $locked->last_contact_at = now();
            }

            if ($next === LeadStatus::Lost) {
                $locked->next_follow_up_at = null;
            }

            $locked->save();

            return $locked;
        });
    }

    /**
     * Close a lead as won because its sale was registered.
     *
     * The sale is the proof, so the lead is won from any status and not only
     * from the ones that a person can move to `won` in the transition matrix.
     */
    public function markWonFromSale(Lead $lead): void
    {
        DB::transaction(function () use ($lead): void {
            $locked = Lead::whereKey($lead->getKey())->lockForUpdate()->firstOrFail();

            $locked->status = LeadStatus::Won;
            $locked->next_follow_up_at = null;
            $locked->save();
        });
    }
}
