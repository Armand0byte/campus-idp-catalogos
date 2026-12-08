<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthException;
use App\Services\TokenService;
use Closure;
use Illuminate\Http\Request;

/** Uso: ->middleware(['jwt', 'rol:ADMIN,SOPORTE']). Va DESPUÉS de 'jwt'. */
class RequiereRol
{
    public function __construct(private TokenService $tokens) {}

    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $rol = $request->user() ? $this->tokens->rol($request->user()) : '';
        if (! in_array($rol, array_map('strtoupper', $roles), true)) {
            throw new AuthException('ERR_SIN_PERMISO', 'No tienes permiso para realizar esta acción.', 403);
        }
        return $next($request);
    }
}
