<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consulta de catálogos (solo lectura). Dos formas de entrar:
 *  - Otras aplicaciones del campus: llave `X-API-Key` (sin sesión de usuario).
 *  - La PWA: la sesión de cualquier persona autenticada (`Authorization: Bearer`), según la matriz de
 *    permisos de la Etapa 2 («Consulta de catálogos», actor Autenticado). Se valida igual que en `jwt`:
 *    firma, vigencia, revocación y cuenta ACTIVA.
 *
 * Si llega una llave, manda la llave: una llave inválida no se «rescata» con una sesión.
 */
class AutorizarConsultaCatalogos
{
    public function __construct(private readonly AutenticarJwt $sesion) {}

    public function handle(Request $request, Closure $next): Response
    {
        $llave = (string) $request->header('X-API-Key', '');

        if ($llave !== '') {
            $hash = hash('sha256', $llave);
            foreach (config('catalogos.llaves_sha256') as $permitido) {
                if (hash_equals($permitido, $hash)) {
                    return $next($request);
                }
            }
        } elseif ($request->bearerToken()) {
            return $this->sesion->handle($request, $next);
        }

        return response()->json([
            'error_code' => 'ERR_CREDENCIAL',
            'mensaje' => 'Se requiere una llave válida de consulta de catálogos o una sesión iniciada.',
        ], 401);
    }
}
