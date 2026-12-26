<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Models\Vehicle;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RegisterSaleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The vehicle is resolved from the payload because the sale is created
     * without the vehicle in the route. A vehicle outside the scope of the
     * user is reported as missing.
     */
    public function authorize(): Response
    {
        $vehicleId = $this->input('vehicle_id');

        if (! is_string($vehicleId)) {
            // A missing or malformed identifier is reported by the validation.
            return Response::allow();
        }

        $vehicle = Vehicle::find($vehicleId);

        return $vehicle === null ? Response::denyAsNotFound() : Gate::inspect('update', $vehicle);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * A seller registers the sale but does not set the profitability or the
     * commission: those amounts are established by the administration.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $isSeller = $this->user()?->role?->name === UserRole::Seller;
        $amounts = $isSeller
            ? ['prohibited']
            : ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'];

        return [
            'vehicle_id' => ['required', 'uuid', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
            'customer_id' => ['required', 'uuid', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'lead_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'final_sale_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'front_end_gross' => $amounts,
            'back_end_gross' => $amounts,
            'commission_amount' => $amounts,
            'bonus_amount' => $amounts,
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
            'sold_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
