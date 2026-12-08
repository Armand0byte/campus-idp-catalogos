<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Usuarios\ImportarUsuariosRequest;
use App\Services\ImportacionUsuariosService;
use App\Support\ActorBitacora;
use Illuminate\Http\JsonResponse;

/**
 * CU-04, carga masiva de usuarios por CSV (Estudiante B).
 */
class ImportacionUsuariosController extends Controller
{
    public function __construct(private readonly ImportacionUsuariosService $service) {}

    public function importar(ImportarUsuariosRequest $request): JsonResponse
    {
        $archivo = $request->file('archivo');

        $resultado = $this->service->procesar(
            (string) file_get_contents($archivo->getRealPath()),
            $archivo->getClientOriginalName(),
            ActorBitacora::usuario($request->user()->id, $request),
        );

        return response()->json($resultado);
    }
}
