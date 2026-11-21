<?php

namespace App\Services\AI;

use App\Models\AiCredential;
use App\Services\AI\Contracts\AiProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GeminiService
{
    private const REQUEST_TIMEOUT = 15;

    /** Límite total (segundos) de generateContent: con la UI síncrona, el peor caso no debe superarlo. */
    private const TOTAL_DEADLINE = 20;

    private const MAX_RETRIES_PER_KEY = 2;

    /**
     * Contexto explícito para procesos sin usuario autenticado (consola).
     * En web se deja null y el resolver usa la empresa activa del usuario.
     */
    private ?int $organizationId = null;

    public function __construct(
        protected AiKeyResolver $resolver,
        protected AiProviderRegistry $registry,
        protected AiRequestContext $context,
        protected AiModelResolver $models,
    ) {}

    /**
     * Contexto explícito de empresa; si no se indica, se usa el del proceso
     * (cron de ideas) y, en último término, el del usuario activo.
     */
    public function forOrganization(?int $organizationId): static
    {
        $this->organizationId = $organizationId;

        return $this;
    }

    public function generateContent(string $prompt): string
    {
        $organizationId = $this->organizationId ?? $this->context->organizationId();

        $keys = $this->resolver->keysFor('gemini', null, $organizationId);

        if ($keys === []) {
            throw new \RuntimeException(
                'No hay claves de Gemini configuradas. Añade tu clave en Generador IA → Claves o pide a un administrador que configure la clave de la empresa.'
            );
        }

        $provider = $this->registry->forProvider('gemini');
        $model = $this->models->modelFor('gemini', $organizationId);
        $errors = [];
        $deadline = microtime(true) + self::TOTAL_DEADLINE;

        foreach ($keys as $index => $keyRef) {
            if (microtime(true) >= $deadline) {
                break;
            }

            try {
                $content = $this->callWithRetry($provider, $prompt, $keyRef->key, $deadline, $model);
                $this->registerSuccess($keyRef);

                return $content;
            } catch (ModelUnavailableException $e) {
                $this->registerFailure($keyRef, $e);
                Log::warning("Gemini model unavailable: {$e->getMessage()}");

                $fallback = $this->fallbackModel($model);

                if ($fallback === null || microtime(true) >= $deadline) {
                    $errors[] = 'key #'.($index + 1).': '.$e->getMessage();

                    continue;
                }

                // El modelo elegido no sirve para esta clave (retirado o
                // saturado): pasamos al modelo de respaldo y lo mantenemos
                // para el resto de claves.
                $model = $fallback;

                try {
                    $content = $this->callWithRetry($provider, $prompt, $keyRef->key, $deadline, $model);
                    $this->registerSuccess($keyRef);

                    return $content;
                } catch (\Throwable $fallbackError) {
                    $errors[] = 'key #'.($index + 1).' (respaldo): '.$this->describe($fallbackError);
                    $this->registerFailure($keyRef, $fallbackError);
                    Log::warning("Gemini key failed with fallback model: {$fallbackError->getMessage()}");

                    continue;
                }
            } catch (\Throwable $e) {
                $errors[] = 'key #'.($index + 1).': '.$this->describe($e);
                $this->registerFailure($keyRef, $e);
                Log::warning("Gemini key failed: {$e->getMessage()}");

                continue;
            }
        }

        $details = implode('; ', array_slice($errors, -6));

        throw new \RuntimeException(
            "No fue posible generar contenido con las API keys disponibles. {$details}. "
            .'Revisa las claves y el modelo en Claves de API (/settings/keys).'
        );
    }

    private function callWithRetry(
        AiProvider $provider,
        string $prompt,
        string $key,
        float $deadline,
        ?string $model = null
    ): string {
        $lastError = null;

        for ($retry = 0; $retry < self::MAX_RETRIES_PER_KEY; $retry++) {
            if (microtime(true) >= $deadline) {
                break;
            }

            try {
                $timeout = max(1, min(
                    self::REQUEST_TIMEOUT,
                    (int) ceil($deadline - microtime(true))
                ));

                return $provider->generate($prompt, $key, $timeout, $model);
            } catch (\Throwable $e) {
                $lastError = $e;

                // El modelo no sirve (retirado o saturado): reintentar con la
                // misma clave no aporta. Cortamos para dejar presupuesto al
                // modelo de respaldo.
                if ($e instanceof ModelUnavailableException) {
                    break;
                }

                if ($retry < self::MAX_RETRIES_PER_KEY - 1) {
                    $sleepMicros = 300000 * ($retry + 1);
                    if (microtime(true) + $sleepMicros / 1_000_000 >= $deadline) {
                        break;
                    }
                    usleep($sleepMicros);
                }
            }
        }

        throw $lastError ?? new \RuntimeException(
            'Gemini: tiempo agotado ('.self::TOTAL_DEADLINE.'s).'
        );
    }

    /**
     * Modelo de respaldo cuando el elegido ya no existe (404) o está saturado
     * (503). Se configura en config/ai.php y se valida contra el catálogo.
     */
    private function fallbackModel(string $current): ?string
    {
        $fallback = trim((string) config('ai.providers.gemini.fallback_model', ''));

        return ($fallback !== '' && $fallback !== $current) ? $fallback : null;
    }

    private function describe(\Throwable $e): string
    {
        if ($e instanceof ModelUnavailableException) {
            return $e->getMessage();
        }

        return AiErrorClassifier::isRateLimit($e) ? 'rate-limit' : get_class($e);
    }

    /**
     * Estado de la clave en el panel (no dispara eventos ni auditoría).
     */
    private function registerSuccess(KeyRef $keyRef): void
    {
        $this->updateCredential($keyRef, [
            'last_used_at' => now(),
            'last_status' => AiCredential::STATUS_OK,
            'last_error' => null,
            'last_checked_at' => now(),
        ]);
    }

    private function registerFailure(KeyRef $keyRef, \Throwable $e): void
    {
        $this->updateCredential($keyRef, [
            'last_status' => AiErrorClassifier::isRateLimit($e)
                ? AiCredential::STATUS_RATE_LIMIT
                : AiCredential::STATUS_ERROR,
            'last_error' => Str::limit($e->getMessage(), 240),
            'last_checked_at' => now(),
        ]);
    }

    private function updateCredential(KeyRef $keyRef, array $values): void
    {
        if (! $keyRef->isFromPanel()) {
            return;
        }

        AiCredential::query()
            ->withoutGlobalScope('organization')
            ->whereKey($keyRef->credentialId)
            ->update($values + ['updated_at' => now()]);
    }
}
