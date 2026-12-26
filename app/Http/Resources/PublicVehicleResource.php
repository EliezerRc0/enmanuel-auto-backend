<?php

namespace App\Http\Resources;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public representation of a vehicle.
 *
 * The stock number, the internal identifiers of the seller and the dealership
 * administration data are intentionally omitted from the public catalog.
 *
 * @mixin Vehicle
 */
class PublicVehicleResource extends JsonResource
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
            'slug' => $this->slug,
            'year' => $this->year,
            'price' => $this->price,
            'msrp' => $this->msrp,
            'currency' => $this->currency,
            'mileage' => $this->mileage,
            'condition' => $this->condition,
            'body_type' => $this->body_type,
            'exterior_color' => $this->exterior_color,
            'interior_color' => $this->interior_color,
            'transmission' => $this->transmission,
            'fuel_type' => $this->fuel_type,
            'drivetrain' => $this->drivetrain,
            'engine' => $this->engine,
            'doors' => $this->doors,
            'seats' => $this->seats,
            'description' => $this->description,
            'is_featured' => $this->is_featured,
            'published_at' => $this->published_at,
            'brand' => $this->whenLoaded('vehicleModel', fn () => $this->vehicleModel?->brand
                ? ['id' => $this->vehicleModel->brand->id, 'name' => $this->vehicleModel->brand->name, 'logo_url' => $this->vehicleModel->brand->logo_url]
                : null),
            'model' => $this->whenLoaded('vehicleModel', fn () => $this->vehicleModel
                ? ['id' => $this->vehicleModel->id, 'name' => $this->vehicleModel->name]
                : null),
            'trim' => $this->whenLoaded('trim', fn () => $this->trim
                ? ['id' => $this->trim->id, 'name' => $this->trim->name]
                : null),
            'images' => VehicleImageResource::collection($this->whenLoaded('images')),
            'features' => VehicleFeatureResource::collection($this->whenLoaded('features')),
            'seller' => $this->whenLoaded('seller', fn () => $this->seller
                ? [
                    'display_name' => $this->seller->display_name,
                    'slug' => $this->seller->slug,
                    'profile_image_url' => $this->seller->profile_image_url,
                    'whatsapp_number' => $this->seller->whatsapp_number,
                    'instagram_username' => $this->seller->instagram_username,
                ]
                : null),
            'dealership' => $this->whenLoaded('dealership', fn () => $this->dealership
                ? [
                    'name' => $this->dealership->name,
                    'city' => $this->dealership->city,
                    'state' => $this->dealership->state,
                    'phone' => $this->dealership->phone,
                    'timezone' => $this->dealership->timezone,
                ]
                : null),
        ];
    }
}
