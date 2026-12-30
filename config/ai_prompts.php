<?php

/*
|--------------------------------------------------------------------------
| Opciones de prompts de IA
|--------------------------------------------------------------------------
|
| Schema de las opciones que la UI puede configurar (por empresa y por
| usuario) y que el backend inyecta en el prompt maestro de cada acción.
|
| El prompt maestro (rol, reglas y formato de salida obligatorio) sigue
| viviendo en App\Services\AI\Prompts: aquí solo se declaran los parámetros
| configurables. Los defaults reproducen el comportamiento histórico.
|
| Tipos: text | textarea | number (min/max) | toggle (bool) | select (options)
|
*/

return [

    'max_extra_instructions' => 2000,

    'languages' => [
        'es' => 'español',
        'en' => 'inglés',
        'pt' => 'portugués',
    ],

    'actions' => [

        'profile' => [
            'label' => 'Perfil de contenido',
            'description' => 'Contexto de marca y estilo que se aplica a todas las acciones de IA.',
            'options' => [
                'nicho' => [
                    'label' => 'Nicho o tipo de negocio',
                    'type' => 'text',
                    'default' => 'turismo en Cusco',
                    'max_length' => 120,
                    'help' => 'Ej.: turismo en Cusco, gastronomía, fitness.',
                ],
                'audiencia' => [
                    'label' => 'Audiencia a la que está orientado',
                    'type' => 'textarea',
                    'default' => 'viajeros jovenes, parejas y familias que desean conocer mas sobre cada destino antes de visitarlo',
                    'max_length' => 500,
                    'help' => 'Describe a quién le habla el contenido.',
                ],
                'tono' => [
                    'label' => 'Tono de voz',
                    'type' => 'text',
                    'default' => 'dinámico, natural y moderno',
                    'max_length' => 160,
                    'help' => 'Cómo quieres que suene el contenido.',
                ],
                'idioma' => [
                    'label' => 'Idioma de salida',
                    'type' => 'select',
                    'default' => 'es',
                    'options' => [
                        'es' => 'Español',
                        'en' => 'Inglés',
                        'pt' => 'Portugués',
                    ],
                ],
                'emojis' => [
                    'label' => 'Emojis en copy y títulos',
                    'type' => 'select',
                    'default' => 'algunos',
                    'options' => [
                        'no' => 'No incluir',
                        'pocos' => 'Pocos',
                        'algunos' => 'Algunos',
                        'muchos' => 'Bastantes',
                    ],
                    'help' => 'Nivel de emojis permitido en copy y títulos. El guion y las frases nunca llevan emojis.',
                ],
                'cta_url' => [
                    'label' => 'URL para la llamada a la acción',
                    'type' => 'text',
                    'default' => 'https://machupicchu.center',
                    'max_length' => 200,
                    'help' => 'Opcional. Se usa en el CTA del copy.',
                ],
                'cta_telefono' => [
                    'label' => 'Teléfono / WhatsApp para el CTA',
                    'type' => 'text',
                    'default' => '+51 932 222 271',
                    'max_length' => 60,
                ],
                'palabras_clave' => [
                    'label' => 'Palabras clave',
                    'type' => 'text',
                    'default' => '',
                    'max_length' => 400,
                    'help' => 'Opcional. Sepáralas con comas para reforzar SEO y el foco del contenido.',
                ],
            ],
        ],

        'script' => [
            'label' => 'Guion',
            'description' => 'Genera el texto de voz en off para un YouTube Short.',
            'options' => [
                'duracion_segundos' => [
                    'label' => 'Duración del guion (segundos)',
                    'type' => 'number',
                    'default' => 60,
                    'min' => 20,
                    'max' => 90,
                    'help' => 'Duración objetivo del guion completo.',
                ],
                'tipo_hook' => [
                    'label' => 'Tipo de hook',
                    'type' => 'select',
                    'default' => 'auto',
                    'options' => [
                        'auto' => 'Variado (automático)',
                        'advertencia' => 'Advertencia',
                        'error' => 'Error común',
                        'sorpresa' => 'Sorpresa',
                        'comparacion' => 'Comparación',
                        'pregunta' => 'Pregunta',
                        'restriccion' => 'Restricción',
                        'curiosidad' => 'Curiosidad',
                    ],
                ],
                'nivel_detalle' => [
                    'label' => 'Nivel de detalle',
                    'type' => 'select',
                    'default' => 'medio',
                    'options' => [
                        'breve' => 'Breve',
                        'medio' => 'Medio',
                        'detallado' => 'Detallado',
                    ],
                ],
                'incluir_cta' => [
                    'label' => 'Incluir CTA final',
                    'type' => 'toggle',
                    'default' => true,
                ],
            ],
        ],

        'copy' => [
            'label' => 'Copy',
            'description' => 'Convierte el guion en título, descripción, CTA, hashtags y tags.',
            'options' => [
                'lineas_descripcion' => [
                    'label' => 'Líneas de la descripción',
                    'type' => 'number',
                    'default' => 12,
                    'min' => 6,
                    'max' => 20,
                ],
                'cantidad_hashtags' => [
                    'label' => 'Cantidad de hashtags',
                    'type' => 'number',
                    'default' => 12,
                    'min' => 3,
                    'max' => 15,
                    'help' => 'Recomendado entre 10 y 15 para Shorts.',
                ],
                'cantidad_tags' => [
                    'label' => 'Cantidad de tags SEO',
                    'type' => 'number',
                    'default' => 20,
                    'min' => 10,
                    'max' => 25,
                    'help' => 'Recomendado entre 15 y 25 etiquetas.',
                ],
                'max_titulo' => [
                    'label' => 'Máximo de caracteres del título',
                    'type' => 'number',
                    'default' => 60,
                    'min' => 30,
                    'max' => 80,
                ],
                'incluir_cta' => [
                    'label' => 'Incluir CTA',
                    'type' => 'toggle',
                    'default' => true,
                ],
            ],
        ],

        'titles' => [
            'label' => 'Títulos',
            'description' => 'Sugiere títulos alternativos a partir del guion.',
            'options' => [
                'cantidad' => [
                    'label' => 'Cantidad de títulos',
                    'type' => 'number',
                    'default' => 5,
                    'min' => 1,
                    'max' => 10,
                ],
                'max_caracteres' => [
                    'label' => 'Máximo de caracteres por título',
                    'type' => 'number',
                    'default' => 60,
                    'min' => 20,
                    'max' => 90,
                ],
                'estilo' => [
                    'label' => 'Estilo de los títulos',
                    'type' => 'select',
                    'default' => 'auto',
                    'options' => [
                        'auto' => 'Variado (automático)',
                        'curiosidad' => 'Curiosidad',
                        'pregunta' => 'Pregunta',
                        'advertencia' => 'Advertencia',
                        'comparacion' => 'Comparación',
                        'beneficio' => 'Beneficio',
                    ],
                ],
            ],
        ],

        'phrases' => [
            'label' => 'Frases',
            'description' => 'Extrae frases cortas para mostrar en pantalla durante el video.',
            'options' => [
                'cantidad' => [
                    'label' => 'Cantidad de frases',
                    'type' => 'number',
                    'default' => 15,
                    'min' => 5,
                    'max' => 25,
                ],
                'max_palabras' => [
                    'label' => 'Máximo de palabras por frase',
                    'type' => 'number',
                    'default' => 8,
                    'min' => 3,
                    'max' => 12,
                ],
            ],
        ],

    ],

];
