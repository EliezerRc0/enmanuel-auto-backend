<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Vehicle;

use App\Support\VehicleImageStorage;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UploadVehicleImageRequest extends FormRequest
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
        return [
            'image' => [
                'required', 'file', 'image',
                'mimes:'.implode(',', VehicleImageStorage::allowedExtensions()),
                'max:'.config('vehicle_images.max_size_kilobytes'),
            ],
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:160'],
        ];
    }
}
