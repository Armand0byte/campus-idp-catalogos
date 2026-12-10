<?php

return [
    'issuer'           => rtrim((string) env('OIDC_ISSUER', env('APP_URL', 'http://localhost:8010')), '/'),
    'audience'         => env('OIDC_AUDIENCE', 'campus-api'),
    'kid'              => env('OIDC_KID', 'campus-2026-01'),
    'private_key_path' => env('OIDC_PRIVATE_KEY_PATH', storage_path('oidc/private.pem')),
    'public_key_path'  => env('OIDC_PUBLIC_KEY_PATH', storage_path('oidc/public.pem')),
    'access_ttl'       => (int) env('OIDC_ACCESS_TTL', 900),        // 15 min (coincide con openapi.yaml)
    'refresh_ttl'      => (int) env('OIDC_REFRESH_TTL', 604800),    // 7 días
    'code_ttl'         => max(15, min(120, (int) env('OIDC_CODE_TTL', 60))),
    'refresh_cookie'   => 'refresh_token',
    'refresh_path'     => '/api/v1/auth',
];
