<?php

namespace App\Http\Requests\Admin;

use App\Models\Dealership;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveDealershipRequest extends FormRequest
{
    public function authorize(): Response
    {
        $dealership = $this->route('dealership');

        return $dealership ? Gate::inspect('update', $dealership) : Gate::inspect('create', Dealership::class);
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'state' => ['sometimes', 'nullable', 'string', 'max:255'],
            'zip_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'timezone' => ['sometimes', 'timezone'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
