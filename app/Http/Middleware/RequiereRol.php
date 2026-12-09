<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthException;
use App\Services\TokenService;
use Closure;
use Illuminate\Http\Request;

/**
 * Uso: ->middleware(['jwt', 'rol:ADMIN,DOCENTE']). Va DESPUÉS de 'jwt'.
 * Basta con que el usuario tenga uno de los roles indicados entre todos los suyos (roles N:M, CU-07).
 */
class RequiereRol
{
    public function __construct(private TokenService $tokens) {}

    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $suyos = $request->user() ? $this->tokens->roles($request->user()) : [];
        if (array_intersect($suyos, array_map('strtoupper', $roles)) === []) {
            throw new AuthException('ERR_SIN_PERMISO', 'No tienes permiso para realizar esta acción.', 403);
        }
        return $next($request);
    }
}
