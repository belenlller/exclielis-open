<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Server Side Rendering
    |--------------------------------------------------------------------------
    |
    | Configura si Inertia usa SSR para las primeras visitas. Se conservan los
    | valores por defecto del paquete (inertiajs/inertia-laravel v3): habilitar
    | SSR aquí NO lo activa por sí solo — requiere el servicio de render aparte.
    |
    */

    'ssr' => [

        'enabled' => (bool) env('INERTIA_SSR_ENABLED', true),

        'runtime' => env('INERTIA_SSR_RUNTIME', 'node'),

        'ensure_runtime_exists' => (bool) env('INERTIA_SSR_ENSURE_RUNTIME_EXISTS', false),

        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),

        'ensure_bundle_exists' => (bool) env('INERTIA_SSR_ENSURE_BUNDLE_EXISTS', true),

        // 'bundle' => base_path('bootstrap/ssr/ssr.mjs'),

        'throw_on_error' => (bool) env('INERTIA_SSR_THROW_ON_ERROR', false),

    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    |
    | Dónde viven los componentes de página y qué extensiones considerar.
    |
    | IMPORTANTE (motivo de publicar este archivo): el default del paquete es
    | `resource_path('js/pages')` en minúscula, pero este proyecto usa
    | `resources/js/Pages` con `P` mayúscula (heredado del RIS de origen). En Linux el
    | sistema de archivos es case-sensitive, así que el check de existencia en
    | disco (`testing.ensure_pages_exist` = true) buscaba en una carpeta que no
    | existe y fallaba en `assertInertia(...)->component('Foo')`. Con el path
    | corregido el check de existencia vuelve a ser válido en todo el repo.
    |
    */

    'pages' => [

        'ensure_pages_exist' => false,

        'paths' => [

            resource_path('js/Pages'),

        ],

        'extensions' => [

            'js',
            'jsx',
            'svelte',
            'ts',
            'tsx',
            'vue',

        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Testing
    |--------------------------------------------------------------------------
    |
    | En `assertInertia` la aserción intenta localizar el componente como
    | archivo relativo a `pages.paths` y con cualquiera de `pages.extensions`.
    |
    */

    'testing' => [

        'ensure_pages_exist' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | Expose Shared Prop Keys
    |--------------------------------------------------------------------------
    */

    'expose_shared_prop_keys' => true,

    /*
    |--------------------------------------------------------------------------
    | History
    |--------------------------------------------------------------------------
    */

    'history' => [

        'encrypt' => (bool) env('INERTIA_ENCRYPT_HISTORY', false),

    ],

];
