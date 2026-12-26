<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representation of a sale.
 *
 * The profitability of the deal and the internal notes are only exposed to an
 * administrator of the dealership and to a super administrator. The seller sees
 * the price, the payment type and their own commission.
 *
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $managesDealership = $user !== null
            && in_array($user->role->name, [UserRole::Admin, UserRole::SuperAdmin], true);

        return [
            'id' => $this->id,
            'vehicle_id' => $this->vehicle_id,
            'customer_id' => $this->customer_id,
            'seller_id' => $this->seller_id,
            'lead_id' => $this->lead_id,
            'referral_eligible' => $this->when($managesDealership, fn () => $this->lead?->collaborator_id !== null && $this->lead->vehicle_id === $this->vehicle_id),
            'has_referral_bonus' => $this->when($managesDealership, fn () => $this->referralBonus !== null),
            'final_sale_price' => $this->final_sale_price,
            'payment_type' => $this->payment_type,
            'commission_status' => $this->commission_status,
            'commission_amount' => $this->commission_amount,
            'bonus_amount' => $this->bonus_amount,
            'sold_at' => $this->sold_at,
            'front_end_gross' => $this->when($managesDealership, fn () => $this->front_end_gross),
            'back_end_gross' => $this->when($managesDealership, fn () => $this->back_end_gross),
            'notes' => $this->when($managesDealership, fn () => $this->notes),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle
                ? new VehicleResource($this->vehicle)
                : null),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer
                ? new CustomerResource($this->customer)
                : null),
            'seller' => $this->whenLoaded('seller', fn () => $this->seller
                ? new SellerResource($this->seller)
                : null),
        ];
    }
}
