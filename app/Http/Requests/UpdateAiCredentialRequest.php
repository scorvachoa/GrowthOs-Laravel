<?php

namespace App\Http\Requests;

use App\Models\AiCredential;
use App\Services\AI\AiProviderRegistry;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAiCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('credential'));
    }

    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
            'key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('key'))) {
            $this->merge(['key' => trim($this->input('key'))]);
        }
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $key = (string) $this->input('key');

                if ($key === '') {
                    return;
                }

                $credential = $this->route('credential');
                $provider = $credential instanceof AiCredential ? $credential->provider : null;

                if (! $provider || AiProviderRegistry::acceptsKey($provider, $key)) {
                    return;
                }

                $label = config("ai.providers.{$provider}.label", $provider);
                $hint = AiProviderRegistry::prefixHint($provider);
                $validator->errors()->add(
                    'key',
                    "La clave de {$label} debe empezar con \"{$hint}\"."
                );
            },
        ];
    }
}
