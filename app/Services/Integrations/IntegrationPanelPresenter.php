<?php

namespace App\Services\Integrations;

use App\Models\IntegrationCredential;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Arma las props del panel de integraciones para una empresa y sección.
 *
 * Cada proveedor expone sus campos con el origen del valor efectivo
 * (usuario / empresa / .env / predeterminado). Los secretos nunca salen del
 * servidor: sólo se envía una pista y el indicador de si hay valor.
 */
class IntegrationPanelPresenter
{
    public function __construct(protected IntegrationKeyResolver $resolver) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forSection(User $user, int $organizationId, string $section): array
    {
        $list = [];

        foreach ((array) config('integrations.providers', []) as $id => $config) {
            if ((string) ($config['section'] ?? 'keys') !== $section) {
                continue;
            }

            $scope = (string) ($config['scope'] ?? 'company');
            $canManageCompany = $user->can('manageCompany', [IntegrationCredential::class, $id]);
            $canManageOwn = $scope === 'both' && $user->can('manageOwn', [IntegrationCredential::class, $id]);

            $companyRow = $this->rowFor($organizationId, (string) $id, IntegrationCredential::OWNER_ORGANIZATION, 0);

            $ownRow = $canManageOwn
                ? $this->rowFor($organizationId, (string) $id, IntegrationCredential::OWNER_USER, (int) $user->getKey())
                : null;

            $list[] = [
                'id' => (string) $id,
                'label' => (string) ($config['label'] ?? $id),
                'description' => (string) ($config['description'] ?? ''),
                'scope' => $scope,
                'docs_url' => $config['docs_url'] ?? null,
                'can_manage_company' => $canManageCompany,
                'can_manage_own' => $canManageOwn,
                'company' => $canManageCompany ? $this->rowPayload($companyRow, (string) $id) : null,
                'own' => $canManageOwn ? $this->rowPayload($ownRow, (string) $id, $companyRow) : null,
            ];
        }

        return $list;
    }

    private function rowFor(int $organizationId, string $provider, string $ownerType, int $ownerId): ?IntegrationCredential
    {
        return IntegrationCredential::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->where('provider', $provider)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->first();
    }

    /**
     * @param  IntegrationCredential|null  $companyRow  fila de la empresa, para
     *                                                  saber de dónde hereda la personal
     */
    private function rowPayload(?IntegrationCredential $row, string $provider, ?IntegrationCredential $companyRow = null): array
    {
        $fields = [];

        foreach (IntegrationCredential::fieldsFor($provider) as $name => $meta) {
            $isSecret = (bool) ($meta['secret'] ?? false);
            $value = $this->safeValue($row, $name);
            $companyValue = $row?->isOrganizationWide() ? null : $this->safeValue($companyRow, $name);

            $source = match (true) {
                $value !== null => $row?->isOrganizationWide() ? 'company' : 'user',
                $companyValue !== null => 'company',
                $this->resolver->envValue($provider, $name) !== null => 'env',
                $this->resolver->defaultValue($provider, $name) !== null => 'default',
                default => null,
            };

            $fields[] = [
                'name' => $name,
                'label' => (string) ($meta['label'] ?? $name),
                'secret' => $isSecret,
                'required' => (bool) ($meta['required'] ?? false),
                'placeholder' => $meta['placeholder'] ?? null,
                'help' => $meta['help'] ?? null,
                'value' => $isSecret ? null : ($value ?? $companyValue),
                'hint' => $isSecret
                    ? ($value !== null
                        ? IntegrationCredential::hintFor($value)
                        : ($companyValue !== null ? IntegrationCredential::hintFor($companyValue) : null))
                    : null,
                'is_set' => $value !== null,
                'source' => $source,
            ];
        }

        return [
            'id' => $row?->id,
            'fields' => $fields,
            'last_status' => $row?->last_status ?? IntegrationCredential::STATUS_UNTESTED,
            'last_error' => $row?->last_error,
            'last_checked_at' => optional($row?->last_checked_at)->toIso8601String(),
        ];
    }

    private function safeValue(?IntegrationCredential $row, string $field): ?string
    {
        if (! $row) {
            return null;
        }

        try {
            return $row->value($field);
        } catch (DecryptException $e) {
            report($e);

            return null;
        }
    }
}
