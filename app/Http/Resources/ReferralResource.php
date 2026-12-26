<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Lead */
class ReferralResource extends JsonResource
{
    public const RELATIONS = ['customer', 'vehicle.vehicleModel.brand', 'collaborator', 'seller', 'appointments'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $customer = $this->customer;
        $vehicle = $this->vehicle;
        $appointment = $this->appointments->sortByDesc('created_at')->first();

        return [
            'id' => $this->id,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'preferred_appointment_at' => $this->preferred_appointment_at,
            'customer_name' => $customer ? trim($customer->first_name.' '.$customer->last_name) : null,
            'vehicle' => $vehicle ? [
                'id' => $vehicle->id,
                'year' => $vehicle->year,
                'brand' => $vehicle->vehicleModel?->brand?->name,
                'model' => $vehicle->vehicleModel?->name,
            ] : null,
            'appointment' => $appointment ? [
                'id' => $appointment->id, 'status' => $appointment->status, 'start_at' => $appointment->start_at,
            ] : null,
            'seller_slug' => $this->when($request->is('api/v1/admin/*'), fn () => $this->seller?->slug),
            'contact_authorized_at' => $this->when($request->is('api/v1/admin/*'), fn () => $this->referral_contact_authorized_at),
            'collaborator' => $this->when($request->is('api/v1/admin/*'), fn () => $this->collaborator ? [
                'id' => $this->collaborator->id,
                'name' => trim($this->collaborator->first_name.' '.$this->collaborator->last_name),
            ] : null),
        ];
    }
}
