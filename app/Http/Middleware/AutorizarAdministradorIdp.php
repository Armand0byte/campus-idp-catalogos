<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige un usuario ACTIVO con rol ADMIN para la gestión de usuarios.
 *
 * El usuario sale del guard de autenticación (lo aportará el módulo de A, CU-01). Mientras tanto, en
 * local y testing se admite el token provisional de config('usuarios.auth_provisional').
 */
class AutorizarAdministradorIdp
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user() ?? $this->usuarioProvisional($request);

        if (! $usuario instanceof Usuario) {
            return $this->error(401, 'ERR_NO_AUTENTICADO', 'Inicia sesión para continuar.');
        }

        $usuario->loadMissing('roles');

        if ($usuario->estado !== 'ACTIVO' || ! $usuario->tieneRol('ADMIN')) {
            return $this->error(403, 'ERR_SIN_PERMISO', 'No tienes permisos para administrar usuarios.');
        }

        return $next($request);
    }

    private function usuarioProvisional(Request $request): ?Usuario
    {
        $config = config('usuarios.auth_provisional');
        $token = (string) $request->bearerToken();

        if (! $config['habilitado'] || ! app()->environment('local', 'testing')
            || blank($config['token']) || blank($config['correo']) || $token === ''
            || ! hash_equals((string) $config['token'], $token)) {
            return null;
        }

        $usuario = Usuario::whereRaw('LOWER(correo) = ?', [mb_strtolower($config['correo'])])->first();

        if ($usuario) {
            Auth::setUser($usuario);
        }

        return $usuario;
    }

    private function error(int $status, string $codigo, string $mensaje): Response
    {
        return response()->json(['error_code' => $codigo, 'mensaje' => $mensaje, 'detalle' => []], $status);
    }
}
