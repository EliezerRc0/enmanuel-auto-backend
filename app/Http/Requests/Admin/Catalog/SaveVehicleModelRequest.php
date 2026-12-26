<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Catalog;

use App\Models\VehicleModel;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveVehicleModelRequest extends FormRequest
{
    public function authorize(): Response
    {
        $model = $this->route('vehicleModel');

        return $model ? Gate::inspect('update', $model) : Gate::inspect('create', VehicleModel::class);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $model = $this->route('vehicleModel');
        $brandId = $this->input('brand_id', $model?->brand_id);

        return [
            'brand_id' => [$required, 'integer', Rule::exists('brands', 'id')],
            'name' => [
                $required, 'string', 'max:120',
                Rule::unique('vehicle_models', 'name')->where('brand_id', $brandId)->ignore($model),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
