<?php

namespace App\Http\Middleware;

use App\Models\ClienteIntegracion;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas de integración: solo el backend de un sistema del campus con su llave X-API-Key y el permiso indicado.
 * Uso: ->middleware(AutorizarClienteIntegracion::class.':usuarios.leer'). Nunca acepta una sesión de usuario.
 */
class AutorizarClienteIntegracion
{
    public const ATRIBUTO = 'cliente_integracion';

    /** No se escribe en la base en cada petición: basta saber el último uso con esta precisión. */
    private const PRECISION_ULTIMO_USO_SEGUNDOS = 300;

    public function handle(Request $request, Closure $next, string $permiso): Response
    {
        $llave = (string) $request->header('X-API-Key', '');
        $cliente = $llave === '' ? null : $this->buscar(ClienteIntegracion::hashLlave($llave));

        if (! $cliente) {
            return $this->error('ERR_CREDENCIAL', 'Se requiere una llave de integración válida.', 401);
        }
        if (! $cliente->tienePermiso($permiso)) {
            return $this->error('ERR_SIN_PERMISO', 'La llave de este sistema no tiene permiso para esta operación.', 403);
        }

        $this->registrarUso($cliente);
        $request->attributes->set(self::ATRIBUTO, $cliente);

        return $next($request);
    }

    private function buscar(string $hash): ?ClienteIntegracion
    {
        $cliente = ClienteIntegracion::where('llave_sha256', $hash)->first();
        if ($cliente) {
            return $cliente->activo ? $cliente : null;
        }

        // Llaves de Registro creadas antes de los clientes (INTEGRACION_REGISTRO_LLAVES_SHA256 en .env).
        foreach (config('usuarios.integraciones.registro.llaves_sha256') as $permitido) {
            if (hash_equals($permitido, $hash)) {
                return new ClienteIntegracion([
                    'codigo' => 'REGISTRO',
                    'nombre' => 'Registro Académico',
                    'permisos' => ClienteIntegracion::PERMISOS,
                ]);
            }
        }

        return null;
    }

    private function registrarUso(ClienteIntegracion $cliente): void
    {
        if ($cliente->exists
            && ($cliente->ultimo_uso_en === null
                || $cliente->ultimo_uso_en->diffInSeconds(now()) >= self::PRECISION_ULTIMO_USO_SEGUNDOS)) {
            $cliente->forceFill(['ultimo_uso_en' => now()])->saveQuietly();
        }
    }

    private function error(string $codigo, string $mensaje, int $estado): JsonResponse
    {
        return response()->json(['error_code' => $codigo, 'mensaje' => $mensaje, 'detalle' => []], $estado);
    }
}
