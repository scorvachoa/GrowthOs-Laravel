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
     * Guarda el modelo de IA en el alcance indicado (`company` por defecto).
     *
     * - `company`: una entrada por proveedor en organizations.ai_models;
     *   requiere "editar empresa".
     * - `user`: preferencia personal en users.settings.ai_models; requiere
     *   "generate ai" y un modelo vacío limpia el valor (hereda el de la
     *   empresa).
     *
     * El modelo se valida contra el catálogo de config/ai.php.
     */
    public function updateModel(Request $request)
    {
        $user = Auth::user();
        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $request->validate([
            'provider' => ['required', 'string'],
            'model' => ['present', 'nullable', 'string', 'max:100'],
            'scope' => ['nullable', 'string', 'in:user,company'],
        ]);

        $scope = $data['scope'] ?? 'company';

        if ($scope === 'user') {
            abort_unless($user->can('createOwn', AiCredential::class), 403);
        } else {
            abort_unless($user->can('createCompany', AiCredential::class), 403);
        }

        if ($this->models->options($data['provider']) === []) {
            throw ValidationException::withMessages([
                'provider' => 'Ese proveedor no tiene modelos configurables.',
            ]);
        }

        $model = $data['model'] ?? null;

        if ($scope === 'user' && ($model === null || $model === '')) {
            $this->models->storeForUser($user, $data['provider'], null);

            return back()->with('success', 'Modelo personal actualizado.');
        }

        if (! is_string($model) || $model === '') {
            throw ValidationException::withMessages([
                'model' => 'Elige un modelo.',
            ]);
        }

        if (! $this->models->isValid($data['provider'], $model)) {
            throw ValidationException::withMessages([
                'model' => 'Ese modelo no está disponible.',
            ]);
        }

        if ($scope === 'user') {
            $this->models->storeForUser($user, $data['provider'], $model);

            return back()->with('success', 'Modelo personal actualizado.');
        }

        abort_if(! Organization::query()->whereKey($organizationId)->exists(), 403);

        $this->models->storeForOrganization($organizationId, $data['provider'], $model);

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

        $providers = array_map(function (array $provider) use ($organizationId, $canManageCompany, $user) {
            $options = $provider['enabled'] ? $this->models->options($provider['id']) : [];
            $companyModel = $this->models->companyModelFor($provider['id'], $organizationId);

            return [
                ...$provider,
                'model' => $this->models->modelFor($provider['id'], null, $user),
                'company_model' => $companyModel,
                'personal_model' => $this->models->personalModelFor($provider['id'], $user),
                'models' => $options,
                'can_edit_model' => $canManageCompany && $options !== [],
                'can_edit_personal_model' => $user->can('createOwn', AiCredential::class) && $options !== [],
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
