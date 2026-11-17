<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Providers\GeminiProvider;

/**
 * Catálogo de drivers de IA disponibles.
 *
 * El catálogo visible en el panel vive en config/ai.php; aquí sólo se
 * instancian los drivers implementados. Para sumar un proveedor: crear su
 * clase, registrarla acá y activar `ai.providers.<id>.enabled`.
 */
class AiProviderRegistry
{
    /** @var array<string, AiProvider> */
    private array $drivers = [];

    public function __construct()
    {
        $this->drivers = [
            'gemini' => new GeminiProvider,
        ];
    }

    public function has(string $provider): bool
    {
        return isset($this->drivers[$provider]);
    }

    public function forProvider(string $provider): AiProvider
    {
        if (! isset($this->drivers[$provider])) {
            throw new \InvalidArgumentException("Proveedor de IA no soportado: {$provider}");
        }

        return $this->drivers[$provider];
    }

    public function isEnabled(string $provider): bool
    {
        return $this->has($provider) && (bool) config("ai.providers.{$provider}.enabled", false);
    }

    /**
     * Catálogo para la UI: incluye los proveedores aún no habilitados.
     *
     * @return array<int, array{id: string, label: string, enabled: bool, model: string, key_prefix: string|null, docs_url: string|null}>
     */
    public function catalog(): array
    {
        $providers = (array) config('ai.providers', []);
        $catalog = [];

        foreach ($providers as $id => $config) {
            $catalog[] = [
                'id' => $id,
                'label' => (string) ($config['label'] ?? $id),
                'enabled' => $this->isEnabled($id),
                'model' => (string) ($config['model'] ?? ''),
                'key_prefix' => $config['key_prefix'] ?? null,
                'key_length' => $config['key_length'] ?? null,
                'docs_url' => $config['docs_url'] ?? null,
            ];
        }

        return $catalog;
    }
}
