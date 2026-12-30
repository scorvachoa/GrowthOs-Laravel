<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proveedores de IA
    |--------------------------------------------------------------------------
    |
    | Catálogo de proveedores que el panel puede mostrar. `enabled` controla si
    | la UI permite guardar claves: los que están en false aparecen como
    | "Próximamente" sin necesidad de tocar código.
    |
    | `env_keys` apunta a la ruta de configuración que usa el comando
    | `ai:import-env-keys` para copiar claves existentes del .env a la base de
    | datos. En tiempo de ejecución el .env NO es respaldo: sólo se usan las
    | claves guardadas en el panel.
    |
    | `models` es el catálogo de modelos que el panel deja elegir a cada
    | empresa; `model` es el default efectivo cuando la empresa no eligió uno
    | (o cuando eligió uno que ya no está en el catálogo).
    |
    */

    'default' => 'gemini',

    'max_keys_per_provider' => 2,

    // Defaults de contexto del negocio usados por los prompts maestros
    // cuando el perfil de contenido (config/ai_prompts.php) está vacío.
    'business_type' => env('AI_BUSINESS_TYPE', 'turismo en Cusco'),
    'target_audience' => env('AI_TARGET_AUDIENCE', 'viajeros jovenes, parejas y familias que desean conocer mas sobre cada destino antes de visitarlo'),
    'business_url' => env('AI_BUSINESS_URL', 'https://machupicchu.center'),
    'business_phone' => env('AI_BUSINESS_PHONE', '+51 932 222 271'),

    'providers' => [
        'gemini' => [
            'label' => 'Google Gemini',
            'enabled' => true,
            'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
            // Se usa si el modelo elegido deja de existir (404) o está saturado (503).
            'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-flash-lite-latest'),
            'models' => [
                ['value' => 'gemini-3.8-flash', 'label' => 'Gemini 3.8 Flash', 'help' => 'Recomendado'],
                ['value' => 'gemini-flash-latest', 'label' => 'Gemini Flash (última)', 'help' => 'Siempre apunta al último Flash'],
                ['value' => 'gemini-flash-lite-latest', 'label' => 'Gemini Flash Lite (última)', 'help' => 'Más rápido y económico'],
                ['value' => 'gemini-3.1-pro-preview', 'label' => 'Gemini 3.1 Pro (preview)', 'help' => 'Mayor calidad, más lento'],
                ['value' => 'gemini-2.5-pro', 'label' => 'Gemini 2.5 Pro', 'help' => 'Solo claves antiguas'],
                ['value' => 'gemini-2.5-flash', 'label' => 'Gemini 2.5 Flash', 'help' => 'Solo claves antiguas'],
                ['value' => 'gemini-2.5-flash-lite', 'label' => 'Gemini 2.5 Flash Lite', 'help' => 'Solo claves antiguas'],
            ],
            'env_keys' => 'services.gemini.api_keys',
            // Google emite claves nuevas con "AQ." y mantiene las "AIza".
            'key_prefix' => ['AIza', 'AQ.'],
            'key_length' => null,
            'docs_url' => 'https://aistudio.google.com/app/apikey',
        ],

        'openai' => [
            'label' => 'ChatGPT (OpenAI)',
            'enabled' => false,
            'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'env_keys' => 'services.openai.api_key',
            'key_prefix' => 'sk-',
            'key_length' => null,
            'docs_url' => 'https://platform.openai.com/api-keys',
        ],

        'anthropic' => [
            'label' => 'Claude (Anthropic)',
            'enabled' => false,
            'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-5'),
            'env_keys' => 'services.anthropic.api_key',
            'key_prefix' => 'sk-ant-',
            'key_length' => null,
            'docs_url' => 'https://console.anthropic.com/settings/keys',
        ],
    ],

];
