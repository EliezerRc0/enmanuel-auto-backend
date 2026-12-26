<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ReferralBonus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReferralBonus */
class ReferralBonusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $referral = $this->sale?->lead;

        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'referral_id' => $referral?->id,
            'sale_id' => $this->when($request->is('api/v1/admin/*'), $this->sale_id),
            'collaborator' => $this->when($request->is('api/v1/admin/*'), function () use ($referral): ?string {
                $collaborator = $referral?->collaborator;

                return $collaborator ? trim($collaborator->first_name.' '.$collaborator->last_name) : null;
            }),
        ];
    }
}
