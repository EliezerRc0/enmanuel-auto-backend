<?php

namespace App\Http\Resources;

use App\Models\Dealership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Dealership */
class DealershipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'address' => $this->address,
            'city' => $this->city, 'state' => $this->state, 'zip_code' => $this->zip_code,
            'phone' => $this->phone, 'timezone' => $this->timezone, 'is_active' => $this->is_active,
            'referrals_enabled' => $this->when($request->is('api/v1/admin/*'), fn () => $this->referrals_enabled),
        ];
    }
}
