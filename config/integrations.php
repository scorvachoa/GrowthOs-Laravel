<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Integraciones externas
    |--------------------------------------------------------------------------
    |
    | Catálogo de servicios que consumen una clave de API. `scope` indica quién
    | puede guardarla: "company" (sólo la empresa) o "both" (empresa y usuario).
    | `section` decide dónde se administra: "keys" (/settings/keys) o "company"
    | (empresa → Conexiones sociales).
    |
    | Orden de resolución de cada campo: usuario → empresa → default. La base de
    | datos es la única fuente; el .env no se usa como respaldo.
    |
    | Cada campo:
    | - secret: no se devuelve al frontend (sólo una pista "AIza…F3k2").
    | - required: obligatorio al guardar por primera vez.
    | - default: valor por defecto cuando no hay nada guardado.
    | - prefix: prefijo esperado, se valida al guardar.
    | - rules: reglas de validación adicionales.
    |
    */

    'providers' => [

        'youtube' => [
            'label' => 'YouTube',
            'description' => 'Estadísticas del canal y comentarios de los últimos videos.',
            'scope' => 'company',
            'section' => 'company',
            'docs_url' => 'https://console.cloud.google.com/apis/credentials',
            'fields' => [
                'api_key' => [
                    'label' => 'API Key',
                    'secret' => true,
                    'required' => true,
                    'prefix' => 'AIza',
                    'placeholder' => 'AIza...',
                    'rules' => ['string', 'min:20', 'max:200'],
                    'help' => 'Se usa para leer estadísticas y comentarios; no publica nada.',
                ],
            ],
        ],

        'facebook' => [
            'label' => 'Facebook / Instagram',
            'description' => 'App ID y App Secret para canjear tokens de 60 días y refrescarlos solos.',
            'scope' => 'company',
            'section' => 'company',
            'docs_url' => 'https://developers.facebook.com/apps',
            'fields' => [
                'app_id' => [
                    'label' => 'App ID',
                    'secret' => false,
                    'required' => true,
                    'placeholder' => '1234567890',
                    'rules' => ['string', 'max:60'],
                ],
                'app_secret' => [
                    'label' => 'App Secret',
                    'secret' => true,
                    'required' => true,
                    'placeholder' => 'App Secret',
                    'rules' => ['string', 'min:16', 'max:200'],
                    'help' => 'Sin esto, el token pegado dura ~1 hora y no se renueva.',
                ],
            ],
        ],

        'elevenlabs' => [
            'label' => 'ElevenLabs',
            'description' => 'Locuciones del generador de guiones.',
            'scope' => 'both',
            'section' => 'keys',
            'docs_url' => 'https://elevenlabs.io/app/settings/api-keys',
            'fields' => [
                'api_key' => [
                    'label' => 'API Key',
                    'secret' => true,
                    'required' => true,
                    'placeholder' => 'xi-api-key',
                    'rules' => ['string', 'min:20', 'max:200'],
                ],
                'voice_id' => [
                    'label' => 'Voice ID',
                    'secret' => false,
                    'required' => true,
                    'placeholder' => '21m00Tcm4TlvDq8ikWAM',
                    'default' => '21m00Tcm4TlvDq8ikWAM',
                    'rules' => ['string', 'max:80'],
                ],
                'model_id' => [
                    'label' => 'Model ID',
                    'secret' => false,
                    'required' => false,
                    'placeholder' => 'eleven_multilingual_v2',
                    'default' => 'eleven_multilingual_v2',
                    'rules' => ['string', 'max:80'],
                ],
            ],
        ],

        'deepl' => [
            'label' => 'DeepL',
            'description' => 'Traducción de guiones y copy a los idiomas del canal.',
            'scope' => 'both',
            'section' => 'keys',
            'docs_url' => 'https://www.deepl.com/pro-api',
            'fields' => [
                'api_key' => [
                    'label' => 'API Key',
                    'secret' => true,
                    'required' => true,
                    'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx:fx',
                    'rules' => ['string', 'min:10', 'max:200'],
                    'help' => 'Las claves del plan gratuito terminan en :fx.',
                ],
            ],
        ],

    ],

];
