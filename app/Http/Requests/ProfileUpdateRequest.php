<?php

namespace App\Http\Requests;

use App\Support\Avatars;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'max:255',
            ],

            'email' => [
                'required',
                'email',

                Rule::unique('users')
                    ->ignore($this->user()->id),
            ],

            'current_password' => [
                'required_with:password',
                'current_password',
            ],

            'password' => [
                'nullable',
                'min:8',
                'confirmed',
            ],

            'avatar' => [
                'nullable',
                'string',
                'max:'.Avatars::MAX_LENGTH,
                'regex:'.Avatars::PATTERN,
            ],
        ];
    }
}
