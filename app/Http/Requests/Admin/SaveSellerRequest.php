<?php

namespace App\Http\Requests\Admin;

use App\Models\Seller;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveSellerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        $seller = $this->route('seller');

        return $seller ? Gate::inspect('update', $seller) : Gate::inspect('create', Seller::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'uuid', Rule::exists('users', 'id')->whereNull('deleted_at'), Rule::unique('sellers', 'user_id')],
            'dealership_id' => [$this->isMethod('POST') ? 'sometimes' : 'prohibited', 'uuid', Rule::exists('dealerships', 'id')->whereNull('deleted_at')],
            'display_name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'alpha_dash:ascii', 'max:255', Rule::unique('sellers', 'slug')->ignore($this->route('seller'))],
            'biography' => ['sometimes', 'nullable', 'string'],
            'profile_image_url' => ['sometimes', 'nullable', 'url', 'max:255'],
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'instagram_username' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
