<?php

namespace App\Http\Resources;

use App\Models\VehicleModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehicleModel */
class VehicleModelResource extends JsonResource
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
            'brand_id' => $this->brand_id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'brand' => $this->whenLoaded('brand', fn () => $this->brand
                ? new BrandResource($this->brand)
                : null),
            'trims' => VehicleTrimResource::collection($this->whenLoaded('trims')),
        ];
    }
}
