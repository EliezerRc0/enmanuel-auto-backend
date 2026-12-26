<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\EmailAddress;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('customer'));
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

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
     * A contact method cannot be removed unless the other one is present, and
     * a contact cannot be moved to a value that already identifies another
     * customer.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'first_name' => ['sometimes', 'string', 'max:120'],
            'last_name' => ['sometimes', 'string', 'max:120'],
            'email' => [
                'sometimes', 'nullable', 'required_without:phone', 'email', 'max:255',
                Rule::unique('customers', 'email')->ignore($customer)->whereNull('deleted_at'),
            ],
            'phone' => [
                'sometimes', 'nullable', 'required_without:email', 'string', 'max:40', 'regex:/^\+[0-9]{7,15}$/',
                Rule::unique('customers', 'phone')->ignore($customer)->whereNull('deleted_at'),
            ],
            'preferred_language' => ['sometimes', 'nullable', 'string', 'max:10'],
            'preferred_contact_method' => ['sometimes', 'nullable', Rule::in(['email', 'phone', 'whatsapp', 'sms'])],
            'marketing_consent' => ['sometimes', 'boolean'],
        ];
    }
}
