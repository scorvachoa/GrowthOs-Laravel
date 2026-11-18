<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AiCredential;
use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\AiModelResolver;
use App\Services\AI\AiProviderRegistry;
use App\Services\Integrations\IntegrationPanelPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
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
        protected AiModelResolver $models,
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

    /**
     * Guarda el modelo de IA de la empresa (una entrada por proveedor).
     * Sólo administradores con "editar empresa"; el modelo se valida contra
     * el catálogo de config/ai.php.
     */
    public function updateModel(Request $request)
    {
        $organizationId = Auth::user()->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $request->validate([
            'provider' => ['required', 'string'],
            'model' => ['required', 'string', 'max:100'],
        ]);

        if ($this->models->options($data['provider']) === []) {
            throw ValidationException::withMessages([
                'provider' => 'Ese proveedor no tiene modelos configurables.',
            ]);
        }

        if (! $this->models->isValid($data['provider'], $data['model'])) {
            throw ValidationException::withMessages([
                'model' => 'Ese modelo no está disponible.',
            ]);
        }

        $organization = Organization::query()->find($organizationId);
        abort_if(! $organization, 403);

        $aiModels = $organization->ai_models ?? [];
        $aiModels[$data['provider']] = $data['model'];
        $organization->ai_models = $aiModels;
        $organization->save();

        return back()->with('success', 'Modelo de IA actualizado.');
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

        $providers = array_map(function (array $provider) use ($organizationId, $canManageCompany) {
            $options = $provider['enabled'] ? $this->models->options($provider['id']) : [];

            return [
                ...$provider,
                'model' => $this->models->modelFor($provider['id'], $organizationId),
                'models' => $options,
                'can_edit_model' => $canManageCompany && $options !== [],
            ];
        }, $this->registry->catalog());

        return [
            'enabled' => true,
            'providers' => $providers,
            'max_slots' => (int) config('ai.max_keys_per_provider', 2),
            'my_keys' => $myKeys,
            'company_keys' => $companyKeys,
            'can_create_own' => $user->can('createOwn', AiCredential::class),
            'can_manage_company' => $canManageCompany,
            'env_fallback' => $envFallback,
        ];
    }
}
