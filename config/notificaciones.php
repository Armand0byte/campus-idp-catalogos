<?php

return [
    'driver' => env('NOTIFICADOR_CORREO_DRIVER', 'SMTP_LOCAL'),
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'ttl' => [
        'activacion' => (int) env('TOKEN_ACTIVACION_TTL_MIN', 1440),
        'recuperacion' => (int) env('TOKEN_RECUPERACION_TTL_MIN', 30),
    ],
    'limite_activaciones_por_minuto' => (int) env('NOTIFICADOR_ACTIVACIONES_POR_MIN', 20),
    'api_institucional' => [
        'url' => env('NOTIFICADOR_API_URL'),
        'api_key' => env('NOTIFICADOR_API_KEY'),
        'timeout' => (int) env('NOTIFICADOR_API_TIMEOUT', 10),
    ],
];
