<?php

namespace App\Services\Integrations;

use App\Models\IntegrationCredential;
use App\Models\User;
use App\Services\AI\AiRequestContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Resuelve los campos de una integración externa en orden de prioridad:
 *
 *   1. credenciales personales del usuario (sólo si el proveedor es "both")
 *   2. credenciales de la empresa
 *   3. respaldo del .env (config integrations.providers.*.fields.*.env)
 *   4. valor por defecto del catálogo
 *
 * En consola no hay usuario: se usa la empresa del AiRequestContext (la misma
 * que fija el cron de ideas) y sólo se ven las credenciales de la empresa.
 */
class IntegrationKeyResolver
{
    /** @var array<string, string|null> */
    private array $memo = [];

    /** @var array<string, array{user: ?IntegrationCredential, company: ?IntegrationCredential}> */
    private array $rows = [];

    public function value(string $provider, string $field, ?User $user = null, ?int $organizationId = null): ?string
    {
        [$user, $organizationId, $memoKey] = $this->context($provider, $field, $user, $organizationId);

        if (array_key_exists($memoKey, $this->memo)) {
            return $this->memo[$memoKey];
        }

        $rows = $this->rowsFor($provider, $organizationId, $user);

        $value = $this->safeValue($rows['user'], $field)
            ?? $this->safeValue($rows['company'], $field)
            ?? $this->envValue($provider, $field)
            ?? $this->defaultValue($provider, $field);

        return $this->memo[$memoKey] = $value;
    }

    /**
     * De dónde sale cada campo: user, company, env, default o null.
     *
     * @return array<string, string|null>
     */
    public function sourcesFor(string $provider, ?User $user = null, ?int $organizationId = null): array
    {
        [$user, $organizationId] = $this->context($provider, null, $user, $organizationId);

        $rows = $this->rowsFor($provider, $organizationId, $user);
        $sources = [];

        foreach (IntegrationCredential::fieldsFor($provider) as $field => $meta) {
            $sources[$field] = $this->safeValue($rows['user'], $field) !== null ? 'user'
                : ($this->safeValue($rows['company'], $field) !== null ? 'company'
                    : ($this->envValue($provider, $field) !== null ? 'env'
                        : ($this->defaultValue($provider, $field) !== null ? 'default' : null)));
        }

        return $sources;
    }

    /**
     * Valores planos de todos los campos del proveedor (para probar la clave).
     *
     * @return array<string, string|null>
     */
    public function valuesFor(string $provider, ?User $user = null, ?int $organizationId = null): array
    {
        $values = [];

        foreach (array_keys(IntegrationCredential::fieldsFor($provider)) as $field) {
            $values[$field] = $this->value($provider, $field, $user, $organizationId);
        }

        return $values;
    }

    public function envValue(string $provider, string $field): ?string
    {
        $path = config("integrations.providers.{$provider}.fields.{$field}.env");

        if (! $path) {
            return null;
        }

        $raw = Arr::wrap(config($path));

        foreach ($raw as $candidate) {
            $candidate = trim((string) $candidate);

            if ($candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    public function defaultValue(string $provider, string $field): ?string
    {
        $default = config("integrations.providers.{$provider}.fields.{$field}.default");

        return is_string($default) && trim($default) !== '' ? trim($default) : null;
    }

    /**
     * Se llama tras cada escritura del panel para que el resto de la petición
     * (y la siguiente) vea los valores nuevos.
     */
    public function flush(): void
    {
        $this->memo = [];
        $this->rows = [];
    }

    /**
     * @return array{0: ?User, 1: ?int, 2: string}
     */
    private function context(string $provider, ?string $field, ?User $user, ?int $organizationId): array
    {
        $user ??= Auth::user();
        $organizationId ??= $user?->activeOrganizationId()
            ?? app(AiRequestContext::class)->organizationId();

        $scope = (string) config("integrations.providers.{$provider}.scope", 'company');
        $userId = $scope === 'both' ? ($user?->getKey() ?? 0) : 0;

        $memoKey = implode(':', [$provider, $field ?? '*', $organizationId ?? 0, $userId]);

        return [$user, $organizationId, $memoKey];
    }

    /**
     * @return array{user: ?IntegrationCredential, company: ?IntegrationCredential}
     */
    private function rowsFor(string $provider, ?int $organizationId, ?User $user): array
    {
        $cacheKey = implode(':', [$provider, $organizationId ?? 0, $user?->getKey() ?? 0]);

        if (isset($this->rows[$cacheKey])) {
            return $this->rows[$cacheKey];
        }

        $rows = ['user' => null, 'company' => null];

        if ($organizationId) {
            $base = IntegrationCredential::query()
                ->withoutGlobalScope('organization')
                ->where('organization_id', $organizationId)
                ->forProvider($provider);

            if ($user && (string) config("integrations.providers.{$provider}.scope") === 'both') {
                $rows['user'] = (clone $base)
                    ->where('owner_type', IntegrationCredential::OWNER_USER)
                    ->where('owner_id', $user->getKey())
                    ->first();
            }

            $rows['company'] = (clone $base)
                ->where('owner_type', IntegrationCredential::OWNER_ORGANIZATION)
                ->where('owner_id', 0)
                ->first();
        }

        return $this->rows[$cacheKey] = $rows;
    }

    /**
     * Lee un campo tratando un descifrado roto (APP_KEY rotada) como "sin valor"
     * en vez de romper la petición.
     */
    private function safeValue(?IntegrationCredential $row, string $field): ?string
    {
        if (! $row) {
            return null;
        }

        try {
            return $row->value($field);
        } catch (DecryptException $e) {
            report($e);
            $this->markInvalid($row);

            return null;
        }
    }

    private function markInvalid(IntegrationCredential $row): void
    {
        IntegrationCredential::query()
            ->withoutGlobalScope('organization')
            ->whereKey($row->getKey())
            ->update([
                'last_status' => IntegrationCredential::STATUS_INVALID,
                'last_error' => 'No se pudo descifrar la credencial (la APP_KEY cambió). Vuelve a guardarla.',
                'last_checked_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
