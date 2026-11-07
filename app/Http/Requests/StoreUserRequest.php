<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create users');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
            'role' => ['nullable', 'string'],
            'work_group_id' => [
                'nullable',
                Rule::exists('work_groups', 'id')
                    ->where(fn ($q) => $q->where('organization_id', $this->user()->activeOrganizationId())),
            ],
        ];
    }
}
