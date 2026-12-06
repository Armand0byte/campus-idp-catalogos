<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AutorizarConsultaCatalogos
{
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
        }

        return response()->json([
            'error_code' => 'ERR_CREDENCIAL',
            'mensaje' => 'Se requiere una llave válida de consulta de catálogos.',
        ], 401);
    }
}
