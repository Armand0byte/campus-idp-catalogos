<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * INT-01: solo el backend de Registro Académico, con una llave cuyo hash está en
 * INTEGRACION_REGISTRO_LLAVES_SHA256, puede usar las rutas de integración.
 */
class AutorizarIntegracionRegistro
{
    public function handle(Request $request, Closure $next): Response
    {
        $llave = (string) $request->header('X-API-Key', '');

        if ($llave !== '') {
            $hash = hash('sha256', $llave);
            foreach (config('usuarios.integraciones.registro.llaves_sha256') as $permitido) {
                if (hash_equals($permitido, $hash)) {
                    return $next($request);
                }
            }
        }

        return response()->json([
            'error_code' => 'ERR_CREDENCIAL',
            'mensaje' => 'Se requiere una llave válida de integración de Registro Académico.',
            'detalle' => [],
        ], 401);
    }
}
