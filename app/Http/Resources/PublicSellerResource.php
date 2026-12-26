<?php

namespace App\Http\Resources;

use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public profile of a seller.
 *
 * The user account, the internal identifiers and the administration flags are
 * not part of the public profile.
 *
 * @mixin Seller
 */
class PublicSellerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'display_name' => $this->display_name,
            'slug' => $this->slug,
            'biography' => $this->biography,
            'profile_image_url' => $this->profile_image_url,
            'whatsapp_number' => $this->whatsapp_number,
            'instagram_username' => $this->instagram_username,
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
