<?php

namespace App\Services\AI;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Resuelve el modelo de IA de un usuario o de una empresa.
 *
 * Jerarquía: modelo personal (users.settings.ai_models) → modelo de la empresa
 * (organizations.ai_models) → default de config/ai.php. Viaja junto a las
 * claves de IA, que siguen el mismo orden (usuario → empresa → .env), así que
 * cada usuario puede elegir un modelo distinto sin tocar el de la empresa.
 *
 * Un valor ausente, de un proveedor sin catálogo o fuera del catálogo cae al
 * siguiente nivel sin romper la generación.
 *
 * En consola la empresa sale de AiRequestContext y el modelo personal no
 * aplica; en web, del argumento explícito o del usuario autenticado.
 */
class AiModelResolver
{
    public function __construct(protected AiRequestContext $context) {}

    /**
     * Modelo efectivo para un proveedor, usuario y empresa.
     *
     * Pasar una empresa explícita (o estar en consola) desactiva el modelo
     * personal: ese contexto representa a la empresa, no a una persona.
     */
    public function modelFor(string $provider, ?int $organizationId = null, ?User $user = null): string
    {
        if ($this->options($provider) === []) {
            return $this->defaultFor($provider);
        }

        $organizationId ??= $this->context->organizationId();

        if ($organizationId === null) {
            $user ??= Auth::user();
            $organizationId = $user?->activeOrganizationId();
        } else {
            $user = null;
        }

        if ($user) {
            $personal = $this->personalModelFor($provider, $user);

            if ($personal !== null) {
                return $personal;
            }
        }

        return $this->companyModelFor($provider, $organizationId);
    }

    /**
     * Modelo guardado por el usuario (null = hereda el de la empresa).
     */
    public function personalModelFor(string $provider, ?User $user = null): ?string
    {
        $user ??= Auth::user();

        if (! $user || $this->options($provider) === []) {
            return null;
        }

        $model = $this->storedUserModels($user)[$provider] ?? null;

        return is_string($model) && $this->isValid($provider, $model) ? $model : null;
    }

    /**
     * Modelo de la empresa, sin considerar el personal (para mostrar el
     * "heredado" en la pestaña Personal).
     */
    public function companyModelFor(string $provider, ?int $organizationId = null): string
    {
        $default = $this->defaultFor($provider);

        if ($this->options($provider) === []) {
            return $default;
        }

        $organizationId ??= $this->context->organizationId() ?? Auth::user()?->activeOrganizationId();

        if (! $organizationId) {
            return $default;
        }

        $model = $this->storedModels($organizationId)[$provider] ?? null;

        return is_string($model) && $this->isValid($provider, $model) ? $model : $default;
    }

    /**
     * Guarda el modelo de una empresa.
     */
    public function storeForOrganization(int $organizationId, string $provider, string $model): void
    {
        $organization = Organization::query()->find($organizationId);

        if (! $organization) {
            return;
        }

        $models = $organization->ai_models ?? [];
        $models[$provider] = $model;
        $organization->ai_models = $models;
        $organization->save();
    }

    /**
     * Guarda (o limpia, con null/'' → heredar) el modelo personal de un usuario.
     */
    public function storeForUser(User $user, string $provider, ?string $model): void
    {
        $settings = $user->settings ?? [];
        $models = is_array($settings['ai_models'] ?? null) ? $settings['ai_models'] : [];

        if ($model === null || $model === '') {
            unset($models[$provider]);
        } else {
            $models[$provider] = $model;
        }

        if ($models === []) {
            unset($settings['ai_models']);
        } else {
            $settings['ai_models'] = $models;
        }

        $user->settings = $settings;
        $user->save();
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

    /**
     * Modelos elegidos por el usuario en `users.settings.ai_models`.
     *
     * @return array<string, mixed>
     */
    protected function storedUserModels(User $user): array
    {
        $models = $user->settings['ai_models'] ?? [];

        if (is_string($models)) {
            $models = json_decode($models, true);
        }

        return is_array($models) ? $models : [];
    }
}
