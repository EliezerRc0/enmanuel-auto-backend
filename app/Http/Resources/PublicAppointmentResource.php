<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public answer to a booking.
 *
 * It carries the reference of the appointment and its time. The customer, the
 * seller notes and the commercial data are never part of a public response.
 *
 * @mixin Appointment
 */
class PublicAppointmentResource extends JsonResource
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
            'appointment_type' => $this->appointment_type,
            'start_at' => $this->start_at,
            'end_at' => $this->end_at,
            'status' => $this->status,
            'created_at' => $this->created_at,
        ];
    }
}
