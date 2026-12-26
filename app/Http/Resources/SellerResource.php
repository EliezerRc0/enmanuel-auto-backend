<?php

namespace App\Http\Resources;

use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Seller */
class SellerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'dealership_id' => $this->dealership_id,
            'display_name' => $this->display_name, 'slug' => $this->slug, 'biography' => $this->biography,
            'profile_image_url' => $this->profile_image_url, 'whatsapp_number' => $this->whatsapp_number,
            'instagram_username' => $this->instagram_username, 'is_active' => $this->is_active,
        ];
    }
}
