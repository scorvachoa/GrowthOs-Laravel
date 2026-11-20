<?php

namespace App\Http\Requests;

use App\Models\AiCredential;
use App\Services\AI\AiProviderRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAiCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->input('scope') === 'company' ? 'createCompany' : 'createOwn';

        return $this->user()->can($ability, AiCredential::class);
    }

    public function rules(): array
    {
        $registry = app(AiProviderRegistry::class);
        $enabled = collect($registry->catalog())->where('enabled', true)->pluck('id')->all();

        return [
            'scope' => ['required', Rule::in(['user', 'company'])],
            'provider' => ['required', 'string', Rule::in($enabled)],
            'slot' => ['required', 'integer', 'min:1', 'max:'.max(1, (int) config('ai.max_keys_per_provider', 5))],
            'label' => ['nullable', 'string', 'max:60'],
            'key' => ['required', 'string', 'min:20', 'max:500'],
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
                $provider = (string) $this->input('provider');
                $key = (string) $this->input('key');

                if ($key === '' || AiProviderRegistry::acceptsKey($provider, $key)) {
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

    public function messages(): array
    {
        return [
            'scope.required' => 'Indica si la clave es personal o de la empresa.',
            'provider.required' => 'Elige un proveedor de IA.',
            'provider.in' => 'Ese proveedor todavía no está disponible.',
            'slot.required' => 'Elige un hueco para la clave.',
            'slot.max' => 'Sólo hay :max huecos por proveedor.',
            'key.required' => 'Pega la clave de API.',
            'key.min' => 'La clave parece demasiado corta.',
        ];
    }
}
