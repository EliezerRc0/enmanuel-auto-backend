<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SaveSellerAvailabilityExceptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The authorization depends on the seller of the route and is applied by
     * the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
