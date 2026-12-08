<?php

return [
    'issuer'           => env('OIDC_ISSUER', 'http://localhost:8010'),
    'audience'         => env('OIDC_AUDIENCE', 'campus-api'),
    'kid'              => env('OIDC_KID', 'campus-2026-01'),
    'private_key_path' => env('OIDC_PRIVATE_KEY_PATH', storage_path('oidc/private.pem')),
    'public_key_path'  => env('OIDC_PUBLIC_KEY_PATH', storage_path('oidc/public.pem')),
    'access_ttl'       => (int) env('OIDC_ACCESS_TTL', 900),        // 15 min (coincide con openapi.yaml)
    'refresh_ttl'      => (int) env('OIDC_REFRESH_TTL', 604800),    // 7 días
    'code_ttl'         => 60,
    'refresh_cookie'   => 'refresh_token',
    'refresh_path'     => '/api/v1/auth',
    // openapi.yaml usa "ADMIN_IDP" y el router de la PWA exige "ADMIN": se unifica aquí.
    // Acordar con B el valor definitivo y borrar el alias si ya no hace falta.
    'rol_alias'        => ['ADMIN_IDP' => 'ADMIN'],
];
