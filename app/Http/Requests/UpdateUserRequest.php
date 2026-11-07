<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('edit users');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'max:255'],
            'email' => [
                'required',
                'email',
                Rule::unique('users', 'email')
                    ->ignore($this->route('user')),
            ],
            'password' => ['nullable', 'min:8'],
            'role' => ['nullable', 'string'],
            'work_group_id' => [
                'nullable',
                Rule::exists('work_groups', 'id')
                    ->where(fn ($q) => $q->where('organization_id', $this->user()->activeOrganizationId())),
            ],
        ];
    }
}
