<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Enums\LeadSource;
use App\Support\EmailAddress;
use App\Support\PhoneNumber;
use App\Support\PublicSeller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize the contact information before it is validated.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->missing('seller_id')) {
            $sellerId = PublicSeller::idForSlug($this->input('seller_slug'));

            if ($sellerId !== null) {
                $normalized['seller_id'] = $sellerId;
            }
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = EmailAddress::normalize($this->input('email'));
        }

        if (is_string($this->input('phone'))) {
            $normalized['phone'] = PhoneNumber::normalize($this->input('phone'));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The source is attribution data provided by the form and is never used to
     * authorize anything. The internal notes of a lead are not accepted here.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $sellerId = is_string($this->input('seller_id')) ? $this->input('seller_id') : null;

        return [
            'seller_id' => ['required', 'uuid', Rule::exists('sellers', 'id')->whereNull('deleted_at')],
            'vehicle_id' => [
                'sometimes', 'nullable', 'uuid',
                Rule::exists('vehicles', 'id')
                    ->where('seller_id', $sellerId)
                    ->where('is_published', true)
                    ->whereNot('status', 'sold')
                    ->whereNull('deleted_at'),
            ],
            'source' => ['sometimes', Rule::enum(LeadSource::class)],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:40', 'regex:/^\+[0-9]{7,15}$/'],
            'preferred_language' => ['sometimes', 'nullable', 'string', 'max:10'],
            'preferred_contact_method' => ['sometimes', 'nullable', Rule::in(['email', 'phone', 'whatsapp', 'sms'])],
            'marketing_consent' => ['sometimes', 'boolean'],
            'message' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'estimated_budget' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'financing_interested' => ['sometimes', 'boolean'],
            'has_trade_in' => ['sometimes', 'boolean'],
        ];
    }
}
