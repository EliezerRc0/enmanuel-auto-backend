<?php

namespace App\Http\Resources;

use App\Enums\WeekDay;
use App\Models\SellerAvailability;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SellerAvailability */
class SellerAvailabilityResource extends JsonResource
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
            'seller_id' => $this->seller_id,
            'day_of_week' => $this->day_of_week,
            'day' => WeekDay::fromIndex((int) $this->day_of_week)->label(),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'slot_duration_minutes' => $this->slot_duration_minutes,
            'is_active' => $this->is_active,
        ];
    }
}
