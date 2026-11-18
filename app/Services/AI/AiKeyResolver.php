<?php

namespace App\Services\AI;

use App\Models\AiCredential;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Resuelve las claves de un proveedor de IA en orden de prioridad:
 *
 *   1. claves personales del usuario (slots 1..max)
 *   2. claves globales de su empresa (slots 1..max)
 *   3. claves legadas del .env (config services.<provider>)
 *
 * El orden es lo que permite que cada usuario use su propia cuota sin
 * configurar nada: si no tiene clave propia, hereda la de la empresa.
 */
class AiKeyResolver
{
    /** @var array<string, list<KeyRef>> */
    private array $memo = [];

    /**
     * @return list<KeyRef>
     */
    public function keysFor(string $provider, ?User $user = null, ?int $organizationId = null): array
    {
        $user ??= Auth::user();
        $organizationId ??= $user?->activeOrganizationId();

        $memoKey = implode(':', [$provider, $organizationId ?? 0, $user?->id ?? 0]);

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        $keys = [];

        if ($organizationId) {
            foreach ($this->credentialsFor($provider, $organizationId, $user) as $credential) {
                $plain = $this->decryptQuietly($credential);

                if ($plain === null) {
                    continue;
                }

                $keys[] = new KeyRef($plain, $credential->owner_type, $credential->getKey());
            }
        }

        foreach ($this->envKeys($provider) as $envKey) {
            $keys[] = new KeyRef($envKey, AiCredential::SOURCE_ENV);
        }

        return $this->memo[$memoKey] = $keys;
    }

    /**
     * Claves de la empresa, sin las personales. Se usa en procesos sin usuario
     * (por ejemplo el cron de ideas, que itera canales de varias empresas).
     *
     * @return list<KeyRef>
     */
    public function keysForOrganization(int $organizationId, string $provider): array
    {
        return $this->keysFor($provider, null, $organizationId);
    }

    public function flush(): void
    {
        $this->memo = [];
    }

    /**
     * @return Collection<int, AiCredential>
     */
    private function credentialsFor(string $provider, int $organizationId, ?User $user)
    {
        $maxSlot = max(1, (int) config('ai.max_keys_per_provider', 2));

        return AiCredential::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->forProvider($provider)
            ->active()
            ->where('slot', '<=', $maxSlot)
            ->where(function ($query) use ($user) {
                if ($user) {
                    $query->orWhere(function ($own) use ($user) {
                        $own->where('owner_type', AiCredential::OWNER_USER)
                            ->where('owner_id', $user->getKey());
                    });
                }

                $query->orWhere(function ($shared) {
                    $shared->where('owner_type', AiCredential::OWNER_ORGANIZATION)
                        ->where('owner_id', 0);
                });
            })
            ->orderByRaw("CASE WHEN owner_type = 'user' THEN 0 ELSE 1 END")
            ->orderBy('slot')
            ->get();
    }

    private function decryptQuietly(AiCredential $credential): ?string
    {
        try {
            $plain = (string) $credential->key_encrypted;
        } catch (DecryptException $e) {
            report($e);

            $this->markInvalid(
                $credential,
                'No se pudo descifrar la clave (la APP_KEY cambió). Vuelve a guardarla.'
            );

            return null;
        }

        return trim($plain) === '' ? null : trim($plain);
    }

    private function markInvalid(AiCredential $credential, string $message): void
    {
        AiCredential::query()
            ->withoutGlobalScope('organization')
            ->whereKey($credential->getKey())
            ->update([
                'last_status' => AiCredential::STATUS_INVALID,
                'last_error' => $message,
                'last_checked_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * @return list<string>
     */
    private function envKeys(string $provider): array
    {
        $path = config("ai.providers.{$provider}.env_keys");

        if (! $path) {
            return [];
        }

        $value = config($path);

        return collect(Arr::wrap($value))
            ->map(fn ($key) => trim((string) $key))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
