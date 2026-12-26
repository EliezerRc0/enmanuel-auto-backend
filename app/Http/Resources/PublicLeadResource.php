<?php

namespace App\Http\Resources;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public answer to a lead submission.
 *
 * It only carries the reference of the request and its status. The customer
 * contact, the internal notes and the commercial data of the lead are never
 * part of a public response.
 *
 * @mixin Lead
 */
class PublicLeadResource extends JsonResource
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
            'status' => $this->status,
            'created_at' => $this->created_at,
        ];
    }
}
