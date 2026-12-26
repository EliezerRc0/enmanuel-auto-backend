<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateLeadRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('lead'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The status, the customer and the seller are not editable here: the first
     * one has its own operation and the other two are fixed when the lead is
     * created. The vehicle must belong to the seller of the lead.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $lead = $this->route('lead');

        return [
            'vehicle_id' => $lead?->collaborator_id !== null ? ['missing'] : [
                'sometimes', 'nullable', 'uuid',
                Rule::exists('vehicles', 'id')->where('seller_id', $lead?->seller_id)->whereNull('deleted_at'),
            ],
            'message' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'estimated_budget' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'financing_interested' => ['sometimes', 'boolean'],
            'has_trade_in' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'last_contact_at' => ['sometimes', 'nullable', 'date'],
            'next_follow_up_at' => ['sometimes', 'nullable', 'date'],
            'status' => ['prohibited'],
            'customer_id' => ['prohibited'],
            'seller_id' => ['prohibited'],
            'source' => ['prohibited'],
        ];
    }
}
