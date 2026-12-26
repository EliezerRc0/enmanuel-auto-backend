<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Request of the transitions that only carry the notes of the seller:
 * confirm, complete and mark as a no show.
 */
class UpdateAppointmentStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('appointment'));
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'seller_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
