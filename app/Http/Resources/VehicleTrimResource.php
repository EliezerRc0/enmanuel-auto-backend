<?php

namespace App\Http\Resources;

use App\Models\VehicleTrim;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehicleTrim */
class VehicleTrimResource extends JsonResource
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
            'vehicle_model_id' => $this->vehicle_model_id,
            'name' => $this->name,
        ];
    }
}
