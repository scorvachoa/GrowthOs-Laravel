<?php

namespace App\Services\AI;

use App\Models\Organization;
use Illuminate\Support\Facades\Auth;

/**
 * Resuelve el modelo de IA de una empresa.
 *
 * El modelo elegido se guarda en `organizations.ai_models` con la forma
 * `{ proveedor: modelo }` porque viaja junto a las claves de IA (que también
 * son de la empresa). La jerarquía es empresa → default de `config/ai.php`:
 * un valor ausente, de un proveedor sin catálogo o fuera del catálogo cae al
 * default sin romper la generación.
 *
 * En consola la empresa sale de `AiRequestContext`; en web, del argumento
 * explícito o del usuario autenticado (igual que `AiKeyResolver`).
 */
class AiModelResolver
{
    public function __construct(protected AiRequestContext $context) {}

    /**
     * Modelo efectivo para un proveedor y empresa.
     */
    public function modelFor(string $provider, ?int $organizationId = null): string
    {
        $default = $this->defaultFor($provider);
        $organizationId ??= $this->context->organizationId();
        $organizationId ??= Auth::user()?->activeOrganizationId();

        if (! $organizationId || $this->options($provider) === []) {
            return $default;
        }

        $model = $this->storedModels($organizationId)[$provider] ?? null;

        return is_string($model) && $this->isValid($provider, $model) ? $model : $default;
    }

    /**
     * Modelo por defecto del proveedor (config/ai.php). Si el default no está
     * en el catálogo, se usa la primera opción disponible.
     */
    public function defaultFor(string $provider): string
    {
        $default = (string) config("ai.providers.{$provider}.model", '');

        if ($default !== '') {
            return $default;
        }

        return (string) (config("ai.providers.{$provider}.models.0.value") ?? '');
    }

    /**
     * Catálogo de modelos que el panel puede ofrecer.
     *
     * Si `GEMINI_MODEL` apunta a un modelo que no está en la lista, se añade
     * como última opción para que la UI nunca oculte el modelo en uso.
     *
     * @return array<int, array{value: string, label: string, help: string|null}>
     */
    public function options(string $provider): array
    {
        $raw = (array) config("ai.providers.{$provider}.models", []);
        $options = [];

        foreach ($raw as $key => $option) {
            if (is_string($option)) {
                $option = ['value' => $option, 'label' => $option];
            }

            $value = trim((string) ($option['value'] ?? (is_string($key) ? $key : '')));

            if ($value === '' || isset($options[$value])) {
                continue;
            }

            $options[$value] = [
                'value' => $value,
                'label' => (string) ($option['label'] ?? $value),
                'help' => isset($option['help']) ? (string) $option['help'] : null,
            ];
        }

        $default = (string) config("ai.providers.{$provider}.model", '');

        if ($raw !== [] && $default !== '' && ! isset($options[$default])) {
            $options[$default] = [
                'value' => $default,
                'label' => $default,
                'help' => 'Modelo configurado en el servidor',
            ];
        }

        return array_values($options);
    }

    public function isValid(string $provider, string $model): bool
    {
        return in_array($model, array_column($this->options($provider), 'value'), true);
    }

    /**
     * Modelos elegidos por la empresa (lectura cruda: `value()` no castea).
     *
     * @return array<string, mixed>
     */
    protected function storedModels(int $organizationId): array
    {
        $models = Organization::query()->whereKey($organizationId)->value('ai_models');

        if (is_string($models)) {
            $models = json_decode($models, true);
        }

        return is_array($models) ? $models : [];
    }
}
