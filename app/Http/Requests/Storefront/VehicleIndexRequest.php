<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Enums\BodyType;
use App\Enums\Drivetrain;
use App\Enums\FuelType;
use App\Enums\VehicleCondition;
use App\Queries\VehicleCatalogQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleIndexRequest extends FormRequest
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
     * The rules double as the filter whitelist: only the filters listed here
     * are forwarded to the catalog query.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'brand' => ['sometimes', 'nullable', 'string', 'max:60'],
            'model' => ['sometimes', 'nullable', 'string', 'max:60'],
            'trim' => ['sometimes', 'nullable', 'string', 'max:60'],
            'year' => ['sometimes', 'nullable', 'integer', 'between:1900,'.(now()->year + 1)],
            'min_year' => ['sometimes', 'nullable', 'integer', 'between:1900,'.(now()->year + 1)],
            'max_year' => ['sometimes', 'nullable', 'integer', 'between:1900,'.(now()->year + 1)],
            'min_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_mileage' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'condition' => ['sometimes', 'nullable', Rule::enum(VehicleCondition::class)],
            'body_type' => ['sometimes', 'nullable', Rule::enum(BodyType::class)],
            'fuel_type' => ['sometimes', 'nullable', Rule::enum(FuelType::class)],
            'transmission' => ['sometimes', 'nullable', 'string', 'max:40'],
            'drivetrain' => ['sometimes', 'nullable', Rule::enum(Drivetrain::class)],
            'exterior_color' => ['sometimes', 'nullable', 'string', 'max:40'],
            'seller' => ['sometimes', 'nullable', 'string', 'max:120'],
            'featured' => ['sometimes', 'nullable', 'boolean'],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', 'nullable', Rule::in(VehicleCatalogQuery::SORTS)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.VehicleCatalogQuery::PER_PAGE_MAX],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->validated();
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? VehicleCatalogQuery::PER_PAGE_DEFAULT);
    }
}
