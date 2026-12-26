<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Catalog;

use App\Models\VehicleFeature;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveVehicleFeatureRequest extends FormRequest
{
    public function authorize(): Response
    {
        $feature = $this->route('vehicleFeature');

        return $feature ? Gate::inspect('update', $feature) : Gate::inspect('create', VehicleFeature::class);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'category' => ['sometimes', 'nullable', 'string', 'max:60'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:60'],
        ];
    }
}
