<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Support\EmailAddress;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class StoreReferralRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $phone = $this->input('phone');
        $this->merge([
            'email' => is_string($email) ? EmailAddress::normalize($email) : $email,
            'phone' => is_string($phone) ? PhoneNumber::normalize($phone) : $phone,
        ]);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'uuid'],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:40', 'regex:/^\+[0-9]{7,15}$/'],
            'message' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'contact_authorized' => ['required', 'accepted'],
        ];
    }
}
