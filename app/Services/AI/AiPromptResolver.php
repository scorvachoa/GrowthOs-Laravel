<?php

namespace App\Services\AI;

use App\Models\AiPromptSetting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Resuelve las opciones de prompt de IA con jerarquía:
 * defaults de config/ai_prompts.php → perfil empresa → acción empresa →
 * perfil personal → acción personal → overrides de la generación.
 *
 * Las filas guardan solo las claves sobreescritas (sparse); una clave ausente
 * hereda del nivel siguiente. La caché es por request y se limpia tras cada
 * escritura desde el panel.
 */
class AiPromptResolver
{
    public const SCOPE_COMPANY = 'company';

    public const SCOPE_USER = 'user';

    protected array $rowCache = [];

    public function __construct(protected AiRequestContext $context) {}

    public function actions(): array
    {
        return array_keys(config('ai_prompts.actions', []));
    }

    public function actionExists(string $action): bool
    {
        return array_key_exists($action, config('ai_prompts.actions', []));
    }

    public function actionSchema(string $action): array
    {
        return config("ai_prompts.actions.{$action}", []);
    }

    public function profileOptionsSchema(): array
    {
        return $this->actionSchema(AiPromptSetting::ACTION_PROFILE)['options'] ?? [];
    }

    public function actionOptionsSchema(string $action): array
    {
        return $this->actionSchema($action)['options'] ?? [];
    }

    /**
     * Definiciones listas para la UI (incluye choices de los select).
     */
    public function definitionsFor(string $action): array
    {
        $definitions = [];

        foreach ($this->actionOptionsSchema($action) as $key => $definition) {
            $choices = [];

            if (($definition['type'] ?? 'text') === 'select') {
                foreach (($definition['options'] ?? []) as $value => $label) {
                    $choices[] = ['value' => (string) $value, 'label' => (string) $label];
                }
            }

            $definitions[] = [
                'key' => $key,
                'label' => $definition['label'] ?? $key,
                'type' => $definition['type'] ?? 'text',
                'default' => $definition['default'] ?? null,
                'help' => $definition['help'] ?? null,
                'min' => $definition['min'] ?? null,
                'max' => $definition['max'] ?? null,
                'max_length' => $definition['max_length'] ?? null,
                'choices' => $choices,
            ];
        }

        return $definitions;
    }

    /**
     * Defaults de una acción: perfil + opciones propias de la acción.
     */
    public function defaultsFor(string $action): array
    {
        $defaults = $this->defaultsOfSchema($this->profileOptionsSchema());

        if ($action !== AiPromptSetting::ACTION_PROFILE) {
            $defaults = array_merge($defaults, $this->defaultsOfSchema($this->actionOptionsSchema($action)));
        }

        return $defaults;
    }

    /**
     * Opciones efectivas para una generación (empresa + usuario + overrides).
     */
    public function resolve(string $action, ?User $user = null, ?int $organizationId = null, array $overrides = []): array
    {
        [$user, $organizationId] = $this->contextFor($user, $organizationId);

        if (! $organizationId) {
            return array_merge($this->defaultsFor($action), $this->sanitizeOverrides($action, $overrides));
        }

        $options = $this->resolveForScope($action, self::SCOPE_USER, $user, $organizationId);

        return array_merge($options, $this->sanitizeOverrides($action, $overrides));
    }

    /**
     * Opciones efectivas para un alcance concreto (company = solo empresa;
     * user = empresa + personal del usuario).
     */
    public function resolveForScope(
        string $action,
        string $scope,
        ?User $user = null,
        ?int $organizationId = null,
        array $overrides = []
    ): array {
        [$user, $organizationId] = $this->contextFor($user, $organizationId);

        $options = $this->effectiveForScope($action, $scope, $user, $organizationId);

        return array_merge($options, $this->sanitizeOverrides($action, $overrides));
    }

    /**
     * Opciones efectivas del alcance pudiendo excluir una fila concreta
     * (se usa al guardar para comparar contra lo realmente heredado).
     *
     * @param  array{action: string, owner_type: string, owner_id: int}|null  $exclude
     */
    protected function effectiveForScope(
        string $action,
        string $scope,
        ?User $user,
        ?int $organizationId,
        ?array $exclude = null
    ): array {
        $options = $this->defaultsFor($action);

        if (! $organizationId) {
            return $options;
        }

        foreach ($this->chain($action, $scope, $user, $organizationId) as $target) {
            if ($exclude
                && $target['action'] === $exclude['action']
                && $target['owner_type'] === $exclude['owner_type']
                && $target['owner_id'] === $exclude['owner_id']) {
                continue;
            }

            $row = $this->row($target['action'], $target['owner_type'], $target['owner_id'], $organizationId);
            $schema = $target['action'] === AiPromptSetting::ACTION_PROFILE
                ? $this->profileOptionsSchema()
                : $this->actionOptionsSchema($action);
            $options = $this->applyRow($options, $row, $schema);
        }

        return $options;
    }

    /**
     * Instrucciones adicionales combinadas (empresa y, si aplica, personal).
     */
    public function extraInstructions(string $action, ?User $user = null, ?int $organizationId = null): string
    {
        [$user, $organizationId] = $this->contextFor($user, $organizationId);

        if (! $organizationId) {
            return '';
        }

        return $this->composeExtraForScope($action, self::SCOPE_USER, $user, $organizationId);
    }

    public function extraInstructionsForScope(string $action, string $scope, ?User $user = null, ?int $organizationId = null): string
    {
        [$user, $organizationId] = $this->contextFor($user, $organizationId);

        if (! $organizationId) {
            return '';
        }

        return $this->composeExtraForScope($action, $scope, $user, $organizationId);
    }

    /**
     * Datos para la vista previa del panel: opciones efectivas del alcance
     * con los cambios sin guardar encima, e instrucciones combinadas
     * reemplazando la fila que se está editando.
     */
    public function previewData(
        string $action,
        string $scope,
        ?User $user,
        int $organizationId,
        array $options,
        ?string $extraInstructions
    ): array {
        $effective = $this->resolveForScope($action, $scope, $user, $organizationId);
        $overrides = $this->sanitizeOverrides($action, $options);
        $resolvedOptions = array_merge($effective, $overrides);

        $replacements = [];
        $ownerType = $scope === self::SCOPE_COMPANY
            ? AiPromptSetting::OWNER_ORGANIZATION
            : AiPromptSetting::OWNER_USER;

        if ($extraInstructions !== null) {
            $replacements[$action.':'.$ownerType] = trim($extraInstructions);
        }

        $extra = $this->composeExtraForScope($action, $scope, $user, $organizationId, $replacements);

        return [
            'options' => $resolvedOptions,
            'extra_instructions' => $extra,
        ];
    }

    /**
     * Datos de un alcance para el panel: valores efectivos y fila guardada.
     */
    public function panelScopeData(string $action, string $scope, ?User $user, int $organizationId): array
    {
        $ownerType = $scope === self::SCOPE_COMPANY
            ? AiPromptSetting::OWNER_ORGANIZATION
            : AiPromptSetting::OWNER_USER;

        $ownerId = $scope === self::SCOPE_COMPANY ? 0 : (int) $user?->getKey();

        $row = $scope === self::SCOPE_COMPANY || $ownerId
            ? $this->row($action, $ownerType, $ownerId, $organizationId)
            : null;

        return [
            'effective' => $this->resolveForScope($action, $scope, $user, $organizationId),
            'stored' => $row?->options ?? [],
            'extra_instructions' => $row?->extra_instructions ?? '',
            'effective_extra' => $this->composeExtraForScope($action, $scope, $user, $organizationId),
            'has_stored' => $row !== null,
            'updated_at' => $row?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Guarda la configuración de una acción/alcance. Solo persiste las claves
     * que difieren de lo heredado; si no queda nada, borra la fila.
     */
    public function save(
        string $action,
        string $scope,
        int $organizationId,
        array $options,
        ?string $extraInstructions,
        ?User $actor = null
    ): ?AiPromptSetting {
        if (! $this->actionExists($action)) {
            throw ValidationException::withMessages(['action' => 'La acción no es válida.']);
        }

        $actor ??= Auth::user();
        $ownerType = $scope === self::SCOPE_COMPANY
            ? AiPromptSetting::OWNER_ORGANIZATION
            : AiPromptSetting::OWNER_USER;
        $ownerId = $scope === self::SCOPE_COMPANY ? 0 : (int) $actor?->getKey();

        if ($scope === self::SCOPE_USER && ! $ownerId) {
            throw ValidationException::withMessages(['scope' => 'No hay usuario activo para guardar el prompt personal.']);
        }

        $clean = $this->sanitizeOptions($action, $options);
        $schema = $action === AiPromptSetting::ACTION_PROFILE
            ? $this->profileOptionsSchema()
            : $this->actionOptionsSchema($action);

        $target = [
            'action' => $action,
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
        ];
        $inherited = $this->effectiveForScope($action, $scope, $actor, $organizationId, $target);
        $sparse = [];

        foreach ($clean as $key => $value) {
            if (! array_key_exists($key, $schema)) {
                continue;
            }

            $inheritedValue = $inherited[$key] ?? null;

            if (! array_key_exists($key, $inherited) || ! $this->valuesEqual($value, $inheritedValue, $schema[$key])) {
                $sparse[$key] = $value;
            }
        }

        $extra = $extraInstructions !== null ? trim($extraInstructions) : null;
        if ($extra === '') {
            $extra = null;
        }

        $row = $this->row($action, $ownerType, $ownerId, $organizationId);

        if ($sparse === [] && $extra === null) {
            $row?->delete();
            $this->flush();

            return null;
        }

        if ($row === null) {
            $row = new AiPromptSetting([
                'organization_id' => $organizationId,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'action' => $action,
                'created_by' => $actor?->getKey(),
            ]);
        }

        $row->options = $sparse;
        $row->extra_instructions = $extra;
        $row->is_active = true;
        $row->save();

        $this->flush();

        return $row;
    }

    public function reset(string $action, string $scope, int $organizationId, ?User $actor = null): void
    {
        $actor ??= Auth::user();
        $ownerType = $scope === self::SCOPE_COMPANY
            ? AiPromptSetting::OWNER_ORGANIZATION
            : AiPromptSetting::OWNER_USER;
        $ownerId = $scope === self::SCOPE_COMPANY ? 0 : (int) $actor?->getKey();

        if ($scope === self::SCOPE_USER && ! $ownerId) {
            return;
        }

        $this->row($action, $ownerType, $ownerId, $organizationId)?->delete();
        $this->flush();
    }

    public function flush(): void
    {
        $this->rowCache = [];
    }

    /**
     * Valida y normaliza opciones de una acción (sin claves del perfil).
     */
    public function sanitizeOptions(string $action, array $input, bool $includeProfile = false): array
    {
        $schema = $this->actionOptionsSchema($action);

        if ($includeProfile && $action !== AiPromptSetting::ACTION_PROFILE) {
            $schema = array_merge($this->profileOptionsSchema(), $schema);
        }

        $clean = [];

        foreach ($input as $key => $value) {
            if (! is_string($key) || ! array_key_exists($key, $schema)) {
                throw ValidationException::withMessages([
                    'options' => "La opción \"{$key}\" no es válida para esta acción.",
                ]);
            }

            $definition = $schema[$key];
            $type = $definition['type'] ?? 'text';

            if ($type === 'toggle') {
                $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

                if ($bool === null) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El campo \"{$definition['label']}\" debe ser verdadero o falso.",
                    ]);
                }

                $clean[$key] = $bool;
            } elseif ($type === 'number') {
                if (! is_numeric($value)) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El campo \"{$definition['label']}\" debe ser un número.",
                    ]);
                }

                $number = (int) $value;

                if (isset($definition['min']) && $number < $definition['min']) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El campo \"{$definition['label']}\" debe ser al menos {$definition['min']}.",
                    ]);
                }

                if (isset($definition['max']) && $number > $definition['max']) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El campo \"{$definition['label']}\" debe ser como máximo {$definition['max']}.",
                    ]);
                }

                $clean[$key] = $number;
            } elseif ($type === 'select') {
                $value = (string) $value;

                if (! array_key_exists($value, $definition['options'] ?? [])) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El valor de \"{$definition['label']}\" no es válido.",
                    ]);
                }

                $clean[$key] = $value;
            } else {
                if (! is_scalar($value) && $value !== null) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El campo \"{$definition['label']}\" debe ser texto.",
                    ]);
                }

                $text = trim((string) $value);
                $max = $definition['max_length'] ?? null;

                if ($max && mb_strlen($text) > $max) {
                    throw ValidationException::withMessages([
                        "options.{$key}" => "El campo \"{$definition['label']}\" debe tener como máximo {$max} caracteres.",
                    ]);
                }

                $clean[$key] = $text;
            }
        }

        return $clean;
    }

    /**
     * Valida overrides de una generación (acepta claves del perfil y de la acción).
     */
    public function sanitizeOverrides(string $action, array $input): array
    {
        if ($input === []) {
            return [];
        }

        return $this->sanitizeOptions($action, $input, true);
    }

    protected function contextFor(?User $user, ?int $organizationId): array
    {
        $contextOrg = $this->context->organizationId();

        if ($organizationId === null) {
            $organizationId = $contextOrg ?? ($user ?? Auth::user())?->activeOrganizationId();
        }

        if ($user === null && $contextOrg === null) {
            $auth = Auth::user();
            if ($auth && ((int) $auth->activeOrganizationId() === (int) $organizationId || $organizationId === null)) {
                $user = $auth;
            }
        }

        return [$user, $organizationId ? (int) $organizationId : null];
    }

    /**
     * Cadena de filas en orden de precedencia (de menor a mayor).
     *
     * @return array<int, array{action: string, owner_type: string, owner_id: int}>
     */
    protected function chain(string $action, string $scope, ?User $user, int $organizationId): array
    {
        $targets = [[
            'action' => AiPromptSetting::ACTION_PROFILE,
            'owner_type' => AiPromptSetting::OWNER_ORGANIZATION,
            'owner_id' => 0,
        ]];

        if ($action !== AiPromptSetting::ACTION_PROFILE) {
            $targets[] = [
                'action' => $action,
                'owner_type' => AiPromptSetting::OWNER_ORGANIZATION,
                'owner_id' => 0,
            ];
        }

        if ($scope === self::SCOPE_USER && $user) {
            $targets[] = [
                'action' => AiPromptSetting::ACTION_PROFILE,
                'owner_type' => AiPromptSetting::OWNER_USER,
                'owner_id' => (int) $user->getKey(),
            ];

            if ($action !== AiPromptSetting::ACTION_PROFILE) {
                $targets[] = [
                    'action' => $action,
                    'owner_type' => AiPromptSetting::OWNER_USER,
                    'owner_id' => (int) $user->getKey(),
                ];
            }
        }

        return $targets;
    }

    protected function composeExtraForScope(
        string $action,
        string $scope,
        ?User $user,
        int $organizationId,
        array $replacements = []
    ): string {
        $blocks = [];

        foreach ($this->chain($action, $scope, $user, $organizationId) as $target) {
            $row = $this->row($target['action'], $target['owner_type'], $target['owner_id'], $organizationId);
            $key = $target['action'].':'.$target['owner_type'];

            if (array_key_exists($key, $replacements)) {
                $extra = trim((string) $replacements[$key]);
            } else {
                $extra = trim((string) ($row?->extra_instructions ?? ''));
            }

            if ($extra !== '') {
                $blocks[] = $extra;
            }
        }

        return implode("\n\n", array_values(array_unique($blocks)));
    }

    protected function row(string $action, string $ownerType, int $ownerId, int $organizationId): ?AiPromptSetting
    {
        $cacheKey = "{$organizationId}|{$ownerType}|{$ownerId}|{$action}";

        if (array_key_exists($cacheKey, $this->rowCache)) {
            return $this->rowCache[$cacheKey];
        }

        return $this->rowCache[$cacheKey] = AiPromptSetting::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('action', $action)
            ->where('is_active', true)
            ->first();
    }

    public function hasStoredRow(string $action, string $scope, ?User $user, int $organizationId): bool
    {
        $ownerType = $scope === self::SCOPE_COMPANY
            ? AiPromptSetting::OWNER_ORGANIZATION
            : AiPromptSetting::OWNER_USER;
        $ownerId = $scope === self::SCOPE_COMPANY ? 0 : (int) $user?->getKey();

        if ($scope === self::SCOPE_USER && ! $ownerId) {
            return false;
        }

        return $this->row($action, $ownerType, $ownerId, $organizationId) !== null;
    }

    protected function defaultsOfSchema(array $schema): array
    {
        $defaults = [];

        foreach ($schema as $key => $definition) {
            $defaults[$key] = $definition['default'] ?? null;
        }

        return $defaults;
    }

    protected function applyRow(array $options, ?AiPromptSetting $row, array $schema): array
    {
        if (! $row || ! is_array($row->options)) {
            return $options;
        }

        foreach ($schema as $key => $definition) {
            if (! array_key_exists($key, $row->options)) {
                continue;
            }

            $value = $this->castStoredValue($row->options[$key], $definition);
            if ($value !== null) {
                $options[$key] = $value;
            }
        }

        return $options;
    }

    protected function castStoredValue(mixed $value, array $definition): mixed
    {
        $type = $definition['type'] ?? 'text';

        return match ($type) {
            'toggle' => (bool) $value,
            'number' => (int) $value,
            default => $value === null ? null : (string) $value,
        };
    }

    protected function valuesEqual(mixed $value, mixed $inherited, array $definition): bool
    {
        $type = $definition['type'] ?? 'text';

        return match ($type) {
            'toggle' => (bool) $value === (bool) $inherited,
            'number' => (int) $value === (int) $inherited,
            default => (string) $value === (string) $inherited,
        };
    }
}
