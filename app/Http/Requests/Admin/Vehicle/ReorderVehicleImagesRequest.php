<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Vehicle;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReorderVehicleImagesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('vehicle'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $vehicle = $this->route('vehicle');

        return [
            'images' => ['required', 'array', 'min:1', 'max:60'],
            'images.*' => [
                'uuid',
                'distinct',
                Rule::exists('vehicle_images', 'id')->where('vehicle_id', $vehicle?->getKey()),
            ],
        ];
    }
}
