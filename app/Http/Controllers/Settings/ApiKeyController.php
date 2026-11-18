<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AiCredential;
use App\Models\IntegrationCredential;
use App\Models\User;
use App\Services\AI\AiProviderRegistry;
use App\Services\Integrations\IntegrationPanelPresenter;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * Página única de claves de API: claves de IA + integraciones de /settings/keys.
 *
 * YouTube y Facebook/Instagram viven en empresa → Conexiones sociales; aquí
 * sólo se muestran los proveedores marcados con `section = keys`.
 *
 * Las claves de IA se siguen escribiendo por las rutas de /ai/keys (el panel
 * reutiliza AiKeySlot); esta página sólo arma las props de ambas secciones.
 */
class ApiKeyController extends Controller
{
    public function __construct(
        protected AiProviderRegistry $registry,
        protected IntegrationPanelPresenter $presenter,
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
            'integrations' => $this->presenter->forSection($user, $organizationId, 'keys'),
            'back_url' => '/settings',
        ]);
    }

    private function aiProps(User $user, int $organizationId): array
    {
        if (! $user->can('viewAny', AiCredential::class)) {
            return [
                'enabled' => false,
                'providers' => [],
                'max_slots' => (int) config('ai.max_keys_per_provider', 2),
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
            'max_slots' => (int) config('ai.max_keys_per_provider', 2),
            'my_keys' => $myKeys,
            'company_keys' => $companyKeys,
            'can_create_own' => $user->can('createOwn', AiCredential::class),
            'can_manage_company' => $canManageCompany,
            'env_fallback' => $envFallback,
        ];
    }
}
