<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AiCredential;
use App\Models\IntegrationCredential;
use App\Models\User;
use App\Services\AI\AiProviderRegistry;
use App\Services\Integrations\IntegrationKeyResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * Página única de claves de API: claves de IA + integraciones externas.
 *
 * Las claves de IA se siguen escribiendo por las rutas de /ai/keys (el panel
 * reutiliza AiKeySlot); esta página sólo arma las props de ambas secciones.
 */
class ApiKeyController extends Controller
{
    public function __construct(
        protected AiProviderRegistry $registry,
        protected IntegrationKeyResolver $resolver,
    ) {}

    public function index()
    {
        $user = Auth::user();

        abort_unless(
            $user->can('viewAny', AiCredential::class) || $user->can('viewAny', IntegrationCredential::class),
            403
        );

        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        return Inertia::render('Settings/Keys', [
            'ai' => $this->aiProps($user, $organizationId),
            'integrations' => $this->integrationProps($user, $organizationId),
            'back_url' => '/settings',
        ]);
    }

    private function aiProps(User $user, int $organizationId): array
    {
        if (! $user->can('viewAny', AiCredential::class)) {
            return [
                'enabled' => false,
                'providers' => [],
                'max_slots' => (int) config('ai.max_keys_per_provider', 5),
                'my_keys' => [],
                'company_keys' => [],
                'can_create_own' => false,
                'can_manage_company' => false,
                'env_fallback' => [],
            ];
        }

        $credentials = AiCredential::query()
            ->where('organization_id', $organizationId)
            ->orderBy('provider')
            ->orderBy('slot')
            ->get();

        $myKeys = $credentials
            ->where('owner_type', AiCredential::OWNER_USER)
            ->where('owner_id', $user->getKey())
            ->values()
            ->map->toPanelArray();

        $canManageCompany = $user->can('edit empresa');

        $companyKeys = $canManageCompany
            ? $credentials->where('owner_type', AiCredential::OWNER_ORGANIZATION)->values()->map->toPanelArray()
            : [];

        $envFallback = [];
        foreach ($this->registry->catalog() as $provider) {
            $path = config("ai.providers.{$provider['id']}.env_keys");
            $envFallback[$provider['id']] = $provider['enabled'] && $path
                ? ! empty(config($path))
                : false;
        }

        return [
            'enabled' => true,
            'providers' => $this->registry->catalog(),
            'max_slots' => (int) config('ai.max_keys_per_provider', 5),
            'my_keys' => $myKeys,
            'company_keys' => $companyKeys,
            'can_create_own' => $user->can('createOwn', AiCredential::class),
            'can_manage_company' => $canManageCompany,
            'env_fallback' => $envFallback,
        ];
    }

    private function integrationProps(User $user, int $organizationId): array
    {
        $list = [];

        foreach ((array) config('integrations.providers', []) as $id => $config) {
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
