<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Catalog;

use App\Models\VehicleTrim;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveVehicleTrimRequest extends FormRequest
{
    public function authorize(): Response
    {
        $trim = $this->route('vehicleTrim');

        return $trim ? Gate::inspect('update', $trim) : Gate::inspect('create', VehicleTrim::class);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $trim = $this->route('vehicleTrim');
        $modelId = $this->input('vehicle_model_id', $trim?->vehicle_model_id);

        return [
            'vehicle_model_id' => [$required, 'integer', Rule::exists('vehicle_models', 'id')],
            'name' => [
                $required, 'string', 'max:120',
                Rule::unique('vehicle_trims', 'name')->where('vehicle_model_id', $modelId)->ignore($trim),
            ],
        ];
    }
}
