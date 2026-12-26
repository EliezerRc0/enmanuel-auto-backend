<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        $target = $this->route('user');

        return $target ? Gate::inspect('update', $target) : Gate::inspect('create', User::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $isSuperAdmin = $this->user()->role->name === UserRole::SuperAdmin;
        $allowedRoles = $isSuperAdmin ? array_column(UserRole::cases(), 'value') : [UserRole::Seller->value, UserRole::Collaborator->value];

        return [
            'first_name' => [$required, 'string', 'max:255'],
            'last_name' => [$required, 'string', 'max:255'],
            'email' => [$required, 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'password' => [$required, 'string', 'min:12'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
            'role' => [$required, Rule::in($allowedRoles)],
            'dealership_id' => [$isSuperAdmin ? 'sometimes' : 'prohibited', 'nullable', 'uuid', Rule::exists('dealerships', 'id')->whereNull('deleted_at')],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }
}
