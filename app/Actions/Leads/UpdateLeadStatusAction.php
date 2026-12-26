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
        return DB::transaction(function () use ($lead, $next): Lead {
            $locked = Lead::whereKey($lead->getKey())->lockForUpdate()->firstOrFail();
            $current = $locked->status;

            if ($next === LeadStatus::Won) {
                throw ValidationException::withMessages([
                    'status' => ['A lead is marked as won by registering a sale.'],
                ]);
            }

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
}
