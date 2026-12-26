<?php

namespace App\Http\Resources;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Administrative representation of a lead.
 *
 * It includes the internal notes and the commercial data, so it is only
 * reachable by the staff authorized on the lead.
 *
 * @mixin Lead
 */
class LeadResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'seller_id' => $this->seller_id,
            'vehicle_id' => $this->vehicle_id,
            'collaborator_id' => $this->collaborator_id,
            'source' => $this->source,
            'status' => $this->status,
            'message' => $this->message,
            'estimated_budget' => $this->estimated_budget,
            'financing_interested' => $this->financing_interested,
            'has_trade_in' => $this->has_trade_in,
            'notes' => $this->notes,
            'last_contact_at' => $this->last_contact_at,
            'next_follow_up_at' => $this->next_follow_up_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer
                ? new CustomerResource($this->customer)
                : null),
            'seller' => $this->whenLoaded('seller', fn () => $this->seller
                ? new SellerResource($this->seller)
                : null),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle
                ? new VehicleResource($this->vehicle)
                : null),
        ];
    }
}
