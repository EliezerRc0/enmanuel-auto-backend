<?php

namespace App\Http\Resources;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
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
            'dealership_id' => $this->dealership_id,
            'vehicle_model_id' => $this->vehicle_model_id,
            'vehicle_trim_id' => $this->vehicle_trim_id,
            'vin' => $this->vin,
            'stock_number' => $this->stock_number,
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
            'status' => $this->status,
            'slug' => $this->slug,
            'is_featured' => $this->is_featured,
            'is_published' => $this->is_published,
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'brand' => $this->whenLoaded('vehicleModel', fn () => $this->vehicleModel?->brand
                ? new BrandResource($this->vehicleModel->brand)
                : null),
            'model' => $this->whenLoaded('vehicleModel', fn () => $this->vehicleModel
                ? new VehicleModelResource($this->vehicleModel)
                : null),
            'trim' => $this->whenLoaded('trim', fn () => $this->trim
                ? new VehicleTrimResource($this->trim)
                : null),
            'images' => VehicleImageResource::collection($this->whenLoaded('images')),
            'features' => VehicleFeatureResource::collection($this->whenLoaded('features')),
            'seller' => $this->whenLoaded('seller', fn () => $this->seller
                ? new SellerResource($this->seller)
                : null),
            'dealership' => $this->whenLoaded('dealership', fn () => $this->dealership
                ? new DealershipResource($this->dealership)
                : null),
        ];
    }
}
