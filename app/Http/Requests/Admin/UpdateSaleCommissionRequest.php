<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\CommissionStatus;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateSaleCommissionRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateCommission', $this->route('sale'));
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'commission_status' => ['required', Rule::enum(CommissionStatus::class)],
            'commission_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'bonus_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ];
    }
}
