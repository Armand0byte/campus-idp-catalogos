<?php

return [
    /*
     * Llaves antiguas de Registro Académico (hashes SHA-256 separados por comas), anteriores a los clientes de
     * integración. Las llaves nuevas se crean con `php artisan integraciones:crear-cliente` y viven en la base.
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
