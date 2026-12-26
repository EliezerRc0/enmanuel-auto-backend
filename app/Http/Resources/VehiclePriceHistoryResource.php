<?php

namespace App\Http\Resources;

use App\Models\VehiclePriceHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehiclePriceHistory */
class VehiclePriceHistoryResource extends JsonResource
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
            'vehicle_id' => $this->vehicle_id,
            'previous_price' => $this->previous_price,
            'new_price' => $this->new_price,
            'reason' => $this->reason,
            'created_at' => $this->created_at,
            'changed_by' => $this->whenLoaded('changedBy', fn () => $this->changedBy
                ? ['id' => $this->changedBy->id, 'name' => trim($this->changedBy->first_name.' '.$this->changedBy->last_name)]
                : null),
        ];
    }
}
