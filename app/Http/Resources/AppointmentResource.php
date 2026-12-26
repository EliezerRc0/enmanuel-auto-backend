<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Administrative representation of an appointment.
 *
 * The seller notes and the cancellation reason are internal, so this resource
 * is only reachable by the staff authorized on the appointment.
 *
 * @mixin Appointment
 */
class AppointmentResource extends JsonResource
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
            'lead_id' => $this->lead_id,
            'dealership_id' => $this->dealership_id,
            'appointment_type' => $this->appointment_type,
            'start_at' => $this->start_at,
            'end_at' => $this->end_at,
            'local_start_at' => $this->whenLoaded('dealership', fn () => $this->start_at
                ->copy()->setTimezone($this->dealership->timezone)->toIso8601String()),
            'local_end_at' => $this->whenLoaded('dealership', fn () => $this->end_at
                ->copy()->setTimezone($this->dealership->timezone)->toIso8601String()),
            'status' => $this->status,
            'customer_notes' => $this->customer_notes,
            'seller_notes' => $this->seller_notes,
            'cancellation_reason' => $this->cancellation_reason,
            'confirmed_at' => $this->confirmed_at,
            'external_calendar_event_id' => $this->external_calendar_event_id,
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
            'status_history' => AppointmentStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
        ];
    }
}
