<?php

namespace Tests\Concerns;

use App\Models\Usuario;
use App\Services\TokenService;

/**
 * Autentica las peticiones de prueba con un access token real (RS256) emitido por TokenService, igual que
 * la PWA tras el login (CU-01). Las llaves se generan una sola vez por clase de prueba.
 */
trait AutenticaConJwt
{
    /** @var array{privada: string, publica: string}|null */
    private static ?array $llavesJwt = null;

    protected function configurarJwt(): void
    {
        if (self::$llavesJwt === null) {
            $dir = sys_get_temp_dir().'/oidc-test-'.uniqid();
            mkdir($dir);
            $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($llave, $privada);
            file_put_contents("{$dir}/private.pem", $privada);
            file_put_contents("{$dir}/public.pem", openssl_pkey_get_details($llave)['key']);
            self::$llavesJwt = ['privada' => "{$dir}/private.pem", 'publica' => "{$dir}/public.pem"];
        }

        config([
            'oidc.private_key_path' => self::$llavesJwt['privada'],
            'oidc.public_key_path' => self::$llavesJwt['publica'],
            'oidc.issuer' => 'http://localhost',
            'oidc.audience' => 'campus-api',
        ]);
    }

    /**
     * Envía `Authorization: Bearer <jwt>` del usuario en las siguientes peticiones de la prueba.
     */
    protected function actuarComo(Usuario $usuario): static
    {
        $this->configurarJwt();
        [$jwt] = app(TokenService::class)->emitirAccessToken($usuario->load('roles'));

        return $this->withToken($jwt);
    }
}
