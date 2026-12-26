<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Enums\AppointmentType;
use App\Support\EmailAddress;
use App\Support\PhoneNumber;
use App\Support\PublicSeller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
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
     * Only the start time is accepted: the end of the appointment is derived
     * from the duration of the slot, so a client cannot book an arbitrary
     * range. The seller, the vehicle and the lead are verified again when the
     * appointment is created.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'seller_id' => ['required', 'uuid', Rule::exists('sellers', 'id')->whereNull('deleted_at')],
            'vehicle_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
            'lead_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'appointment_type' => ['required', Rule::enum(AppointmentType::class)],
            'start_at' => ['required', 'date'],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:40', 'regex:/^\+[0-9]{7,15}$/'],
            'customer_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
