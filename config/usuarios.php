<?php

return [
    /*
     * Acceso provisional a /api/v1/usuarios mientras el módulo de autenticación (CU-01) no esté integrado.
     * Solo funciona con APP_ENV=local o testing: el token de desarrollo actúa como el usuario ADMIN indicado.
     * En cualquier otro entorno se ignora y las rutas responden 401 hasta que exista el guard definitivo.
     */
    'auth_provisional' => [
        'habilitado' => (bool) env('IDP_AUTH_PROVISIONAL', false),
        'token' => env('IDP_AUTH_PROVISIONAL_TOKEN'),
        'correo' => env('IDP_AUTH_PROVISIONAL_CORREO', 'admin.dev@campus.edu'),
    ],

    /*
     * INT-01: hashes SHA-256 de las llaves con las que Registro Académico da de alta estudiantes.
     * Se generan con `php artisan usuarios:llave-registro`. Varias llaves separadas por comas.
     */
    'integraciones' => [
        'registro' => [
            'llaves_sha256' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('INTEGRACION_REGISTRO_LLAVES_SHA256', ''))
            ))),
        ],
    ],

    /*
     * INT-04: de dónde se obtienen las facultades para validar `unidad_id`.
     * LOCAL usa el módulo de Catálogos de esta misma aplicación; HTTP consume su API (docs/catalogos.md).
     */
    'catalogos' => [
        'driver' => strtoupper(trim((string) env('USUARIOS_CATALOGOS_DRIVER', 'LOCAL'))),
        'url' => env('USUARIOS_CATALOGOS_URL'),
        'api_key' => env('USUARIOS_CATALOGOS_API_KEY'),
        // Acotados: un 0 dejaría la petición sin límite de tiempo o desactivaría la caché.
        'timeout' => max(1, min(30, (int) env('USUARIOS_CATALOGOS_TIMEOUT', 5))),
        'cache_segundos' => max(30, (int) env('USUARIOS_CATALOGOS_CACHE_SEGUNDOS', 300)),
    ],
];
