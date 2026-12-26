<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Vehicle;

use App\Enums\BodyType;
use App\Enums\Drivetrain;
use App\Enums\FuelType;
use App\Enums\UserRole;
use App\Enums\VehicleCondition;
use App\Models\Vehicle;
use App\Support\Slug;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveVehicleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        $vehicle = $this->route('vehicle');

        return $vehicle ? Gate::inspect('update', $vehicle) : Gate::inspect('create', Vehicle::class);
    }

    /**
     * Normalize the identifiers before they are validated.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('vin'))) {
            $normalized['vin'] = Slug::vin($this->input('vin'));
        }

        if (is_string($this->input('stock_number'))) {
            $normalized['stock_number'] = Slug::stockNumber($this->input('stock_number'));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The lifecycle of a vehicle is not edited through this request. The price,
     * the status and the publication have their own operations, and the seller
     * cannot be changed once the vehicle exists because the leads, appointments
     * and sales that reference it are bound to the original seller.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $vehicle = $this->route('vehicle');
        $isCreate = $this->isMethod('POST');
        $required = $isCreate ? 'required' : 'sometimes';
        $modelId = $this->input('vehicle_model_id', $vehicle?->vehicle_model_id);
        $sellerIsOptional = $isCreate && $this->user()?->role?->name === UserRole::Seller;

        return [
            'seller_id' => [
                $isCreate ? ($sellerIsOptional ? 'sometimes' : 'required') : 'prohibited',
                'uuid',
                Rule::exists('sellers', 'id')->whereNull('deleted_at'),
            ],
            'vehicle_model_id' => [$required, 'integer', Rule::exists('vehicle_models', 'id')],
            'vehicle_trim_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('vehicle_trims', 'id')->where('vehicle_model_id', $modelId),
            ],
            'vin' => [$required, 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/'],
            'stock_number' => [$required, 'string', 'max:60'],
            'year' => [$required, 'integer', 'between:1900,'.(now()->year + 1)],
            'price' => [$isCreate ? 'required' : 'prohibited', 'numeric', 'min:0', 'max:99999999.99'],
            'msrp' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'currency' => ['sometimes', 'string', 'size:3', 'in:USD'],
            'mileage' => [$required, 'integer', 'min:0', 'max:9999999'],
            'condition' => [$required, Rule::enum(VehicleCondition::class)],
            'body_type' => [$required, Rule::enum(BodyType::class)],
            'exterior_color' => [$required, 'string', 'max:40'],
            'interior_color' => ['sometimes', 'nullable', 'string', 'max:40'],
            'transmission' => [$required, 'string', 'max:40'],
            'fuel_type' => [$required, Rule::enum(FuelType::class)],
            'drivetrain' => [$required, Rule::enum(Drivetrain::class)],
            'engine' => ['sometimes', 'nullable', 'string', 'max:120'],
            'doors' => ['sometimes', 'nullable', 'integer', 'between:1,10'],
            'seats' => ['sometimes', 'nullable', 'integer', 'between:1,20'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180'],
            'is_featured' => ['sometimes', 'boolean'],
            'feature_ids' => ['sometimes', 'array', 'max:60'],
            'feature_ids.*' => ['integer', 'distinct', Rule::exists('vehicle_features', 'id')],
            'status' => ['prohibited'],
            'is_published' => ['prohibited'],
            'published_at' => ['prohibited'],
        ];
    }
}
