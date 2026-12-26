<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RescheduleAppointmentRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('appointment'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Only the new start time is accepted: the end is derived from the
     * duration of the slot.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'start_at' => ['required', 'date'],
            'seller_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
