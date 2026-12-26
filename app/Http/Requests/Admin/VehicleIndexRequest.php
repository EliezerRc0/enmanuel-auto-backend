<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\VehicleStatus;
use App\Http\Requests\Storefront\VehicleIndexRequest as PublicVehicleIndexRequest;
use Illuminate\Validation\Rule;

/**
 * Filters accepted by the administrative inventory listing.
 *
 * It extends the public catalog filters with the ones that only make sense for
 * the staff: the lifecycle status, the owner seller and the publication flag.
 */
class VehicleIndexRequest extends PublicVehicleIndexRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status' => ['sometimes', 'nullable', Rule::enum(VehicleStatus::class)],
            'seller_id' => ['sometimes', 'nullable', 'uuid'],
            'is_published' => ['sometimes', 'nullable', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 15);
    }
}
