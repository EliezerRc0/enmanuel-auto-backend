<?php

namespace App\Http\Resources;

use App\Models\AppointmentStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AppointmentStatusHistory */
class AppointmentStatusHistoryResource extends JsonResource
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
            'previous_status' => $this->previous_status,
            'new_status' => $this->new_status,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'changed_by' => $this->whenLoaded('changedBy', fn () => $this->changedBy
                ? ['id' => $this->changedBy->id, 'name' => trim($this->changedBy->first_name.' '.$this->changedBy->last_name)]
                : null),
        ];
    }
}
