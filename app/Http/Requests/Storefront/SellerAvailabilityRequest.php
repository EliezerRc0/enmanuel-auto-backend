<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Enums\AppointmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SellerAvailabilityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The date is a local date of the dealership. When it is omitted the
     * current local day is used.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:14'],
            'appointment_type' => ['sometimes', 'nullable', Rule::enum(AppointmentType::class)],
            'vehicle_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
