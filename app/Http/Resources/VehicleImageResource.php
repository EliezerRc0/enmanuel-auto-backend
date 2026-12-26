<?php

namespace App\Http\Resources;

use App\Models\VehicleImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehicleImage */
class VehicleImageResource extends JsonResource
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
            'image_url' => $this->image_url,
            'alt_text' => $this->alt_text,
            'is_primary' => $this->is_primary,
            'display_order' => $this->display_order,
        ];
    }
}
