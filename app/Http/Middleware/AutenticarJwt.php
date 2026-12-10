<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthException;
use App\Models\Usuario;
use App\Services\TokenService;
use Closure;
use Illuminate\Http\Request;

/** Alias 'jwt'. Valida Bearer, revocación y que la cuenta siga ACTIVA (una baja corta el acceso al instante). */
class AutenticarJwt
{
    public function __construct(private TokenService $tokens) {}

    public function handle(Request $request, Closure $next)
    {
        $jwt = $request->bearerToken();
        if (! $jwt) {
            throw new AuthException('ERR_NO_AUTENTICADO', 'Se requiere autenticación.', 401);
        }
        try {
            $claims = $this->tokens->decodificarAccess($jwt, $request->is('oidc/userinfo'));
        } catch (\UnexpectedValueException|AuthException) {
            throw new AuthException('ERR_TOKEN_INVALIDO', 'Token expirado o no válido.', 401);
        }
        $usuario = Usuario::find($claims->sub);
        if (! $usuario || $usuario->estado !== 'ACTIVO') {
            throw new AuthException('ERR_CUENTA_NO_ACTIVA', 'Cuenta no disponible.', 401);
        }
        if ($this->tokens->estaRevocado($claims, $usuario)) {
            throw new AuthException('ERR_TOKEN_REVOCADO', 'Tu sesión ya no es válida.', 401);
        }
        $request->setUserResolver(fn () => $usuario);
        $request->attributes->set('jwt', $claims);
        return $next($request);
    }
}
