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
];
