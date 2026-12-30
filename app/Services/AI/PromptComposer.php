<?php

namespace App\Services\AI;

use App\Models\AiPromptSetting;
use App\Models\User;

/**
 * Compone el prompt final de cada acción: prompt maestro (fijo, con el
 * formato de salida obligatorio) + opciones resueltas (empresa/usuario/
 * generación) + instrucciones adicionales. Es la única vía para generar y
 * para la vista previa del panel.
 */
class PromptComposer
{
    public function __construct(protected AiPromptResolver $resolver) {}

    public function scriptPrompt(string $idea, array $overrides = []): string
    {
        $options = $this->resolver->resolve(AiPromptSetting::ACTION_SCRIPT, null, null, $overrides);
        $extra = $this->resolver->extraInstructions(AiPromptSetting::ACTION_SCRIPT);

        return Prompts::buildScriptPrompt($idea, $options, $extra);
    }

    public function copyPrompt(string $script, array $overrides = []): string
    {
        $options = $this->resolver->resolve(AiPromptSetting::ACTION_COPY, null, null, $overrides);
        $extra = $this->resolver->extraInstructions(AiPromptSetting::ACTION_COPY);

        return Prompts::buildCopyPrompt($script, $options, $extra);
    }

    public function titlesPrompt(string $script, string $title = '', array $overrides = []): string
    {
        $options = $this->resolver->resolve(AiPromptSetting::ACTION_TITLES, null, null, $overrides);
        $extra = $this->resolver->extraInstructions(AiPromptSetting::ACTION_TITLES);

        return Prompts::buildTitlesPrompt($script, $title, $options, $extra);
    }

    public function phrasesPrompt(string $script, array $overrides = []): string
    {
        $options = $this->resolver->resolve(AiPromptSetting::ACTION_PHRASES, null, null, $overrides);
        $extra = $this->resolver->extraInstructions(AiPromptSetting::ACTION_PHRASES);

        return Prompts::buildPhrasesPrompt($script, $options, $extra);
    }

    /**
     * Prompt de vista previa para el panel de configuración. Usa marcadores
     * para los datos que se inyectan en tiempo de generación (idea, guion…).
     */
    public function previewPrompt(
        string $action,
        string $scope,
        array $options,
        ?string $extraInstructions,
        ?User $user,
        int $organizationId
    ): string {
        $data = $this->resolver->previewData(
            $action,
            $scope,
            $user,
            $organizationId,
            $options,
            $extraInstructions
        );

        return $this->composePreview($action, $data['options'], $data['extra_instructions']);
    }

    protected function composePreview(string $action, array $options, string $extra): string
    {
        return match ($action) {
            AiPromptSetting::ACTION_PROFILE => Prompts::buildProfilePreviewPrompt($options, $extra),
            AiPromptSetting::ACTION_SCRIPT => Prompts::buildScriptPrompt('[IDEA DEL VIDEO]', $options, $extra),
            AiPromptSetting::ACTION_COPY => Prompts::buildCopyPrompt('[GUION DEL VIDEO]', $options, $extra),
            AiPromptSetting::ACTION_TITLES => Prompts::buildTitlesPrompt('[GUION DEL VIDEO]', '', $options, $extra),
            AiPromptSetting::ACTION_PHRASES => Prompts::buildPhrasesPrompt('[GUION DEL VIDEO]', $options, $extra),
            default => '',
        };
    }
}
