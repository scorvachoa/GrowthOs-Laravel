<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AiPromptSetting;
use App\Services\AI\AiPromptResolver;
use App\Services\AI\PromptComposer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Página aparte de configuración de prompts de IA (/settings/prompts).
 *
 * Dos alcances: empresa (owner_id = 0) y personal (usuario). La columna
 * derecha de la página muestra la vista previa del prompt maestro compuesto
 * con las opciones en edición.
 */
class PromptController extends Controller
{
    public function __construct(
        protected AiPromptResolver $prompts,
        protected PromptComposer $composer,
    ) {}

    public function index()
    {
        $user = Auth::user();
        Gate::authorize('viewAny', AiPromptSetting::class);

        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $actions = [];

        foreach ($this->prompts->actions() as $action) {
            $schema = $this->prompts->actionSchema($action);

            $actions[$action] = [
                'key' => $action,
                'label' => $schema['label'] ?? $action,
                'description' => $schema['description'] ?? '',
                'definitions' => $this->prompts->definitionsFor($action),
                'company' => $this->prompts->panelScopeData($action, AiPromptResolver::SCOPE_COMPANY, $user, $organizationId),
                'user' => $this->prompts->panelScopeData($action, AiPromptResolver::SCOPE_USER, $user, $organizationId),
            ];
        }

        return Inertia::render('Settings/Prompts', [
            'actions' => $actions,
            'can_manage_company' => $user->can('manageCompany', AiPromptSetting::class),
            'can_manage_own' => $user->can('manageOwn', AiPromptSetting::class),
            'max_extra_instructions' => (int) config('ai_prompts.max_extra_instructions', 2000),
            'back_url' => '/settings',
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        Gate::authorize('viewAny', AiPromptSetting::class);

        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $this->validatedPayload($request);
        $scope = $data['scope'];

        $this->authorizeScope($scope);

        // Si el payload no trae extra_instructions, se conserva la fila actual
        // (null explícito = limpiar). El panel siempre envía el campo.
        $extra = array_key_exists('extra_instructions', $data)
            ? $data['extra_instructions']
            : $this->prompts->panelScopeData($data['action'], $scope, $user, $organizationId)['extra_instructions'];

        $this->prompts->save(
            $data['action'],
            $scope,
            $organizationId,
            $data['options'] ?? [],
            $extra,
            $user
        );

        return back()->with('success', $scope === AiPromptResolver::SCOPE_COMPANY
            ? 'Prompt de la empresa actualizado.'
            : 'Prompt personal actualizado.');
    }

    public function reset(Request $request)
    {
        $user = Auth::user();
        Gate::authorize('viewAny', AiPromptSetting::class);

        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $request->validate([
            'action' => ['required', 'string', Rule::in($this->prompts->actions())],
            'scope' => ['required', 'string', Rule::in([AiPromptResolver::SCOPE_COMPANY, AiPromptResolver::SCOPE_USER])],
        ]);

        $this->authorizeScope($data['scope']);

        $this->prompts->reset($data['action'], $data['scope'], $organizationId, $user);

        return back()->with('success', $data['scope'] === AiPromptResolver::SCOPE_COMPANY
            ? 'Prompt de la empresa restablecido.'
            : 'Prompt personal restablecido.');
    }

    public function preview(Request $request)
    {
        $user = Auth::user();
        Gate::authorize('viewAny', AiPromptSetting::class);

        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $request->validate([
            'action' => ['required', 'string', Rule::in($this->prompts->actions())],
            'scope' => ['required', 'string', Rule::in([AiPromptResolver::SCOPE_COMPANY, AiPromptResolver::SCOPE_USER])],
            'options' => ['nullable', 'array'],
            'extra_instructions' => ['nullable', 'string', 'max:'.(int) config('ai_prompts.max_extra_instructions', 2000)],
        ]);

        $this->authorizeScope($data['scope']);

        $prompt = $this->composer->previewPrompt(
            $data['action'],
            $data['scope'],
            $data['options'] ?? [],
            $data['extra_instructions'] ?? null,
            $user,
            $organizationId
        );

        return response()->json(['prompt' => $prompt]);
    }

    protected function validatedPayload(Request $request): array
    {
        return $request->validate([
            'action' => ['required', 'string', Rule::in($this->prompts->actions())],
            'scope' => ['required', 'string', Rule::in([AiPromptResolver::SCOPE_COMPANY, AiPromptResolver::SCOPE_USER])],
            'options' => ['nullable', 'array'],
            'extra_instructions' => ['nullable', 'string', 'max:'.(int) config('ai_prompts.max_extra_instructions', 2000)],
        ]);
    }

    protected function authorizeScope(string $scope): void
    {
        if ($scope === AiPromptResolver::SCOPE_COMPANY) {
            Gate::authorize('manageCompany', AiPromptSetting::class);
        } else {
            Gate::authorize('manageOwn', AiPromptSetting::class);
        }
    }
}
