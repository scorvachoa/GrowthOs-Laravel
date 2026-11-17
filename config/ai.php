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
    | `env_keys` apunta a la ruta de configuración con las claves legadas del
    | .env; se usan sólo como respaldo cuando no hay claves en la base de datos.
    |
    */

    'default' => 'gemini',

    'max_keys_per_provider' => 5,

    'providers' => [
        'gemini' => [
            'label' => 'Google Gemini',
            'enabled' => true,
            'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
            'env_keys' => 'services.gemini.api_keys',
            'key_prefix' => 'AIza',
            'key_length' => 39,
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
