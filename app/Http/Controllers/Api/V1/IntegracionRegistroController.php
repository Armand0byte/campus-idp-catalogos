<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ActivacionNoEnviadaException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutorizarClienteIntegracion;
use App\Http\Requests\Integraciones\AltaUsuarioRegistroRequest;
use App\Http\Resources\UsuarioRegistroResource;
use App\Services\IntegracionRegistroService;
use App\Support\ActorBitacora;
use Illuminate\Http\JsonResponse;

/**
 * INT-01: altas de estudiantes y docentes que envía el backend de Registro Académico.
 */
class IntegracionRegistroController extends Controller
{
    public function __construct(private readonly IntegracionRegistroService $service) {}

    /**
     * 201 si la cuenta se creó (PENDIENTE, con correo de activación) y 200 si ya existía con el mismo código y correo.
     */
    public function alta(AltaUsuarioRegistroRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $cliente = $request->attributes->get(AutorizarClienteIntegracion::ATRIBUTO);

        try {
            [$usuario, $creado] = $this->service->alta(
                [
                    'codigo' => $datos['codigo'],
                    'nombres' => $datos['nombres'],
                    'apellidos' => $datos['apellidos'],
                    'correo' => $datos['correo'],
                    'unidad_id' => $datos['unidad_id'] ?? null,
                ],
                $request->tipo(),
                ActorBitacora::integracion($cliente->codigo, $request),
            );
        } catch (ActivacionNoEnviadaException $e) {
            // La cuenta se creó; el correo lo reenvía un administrador desde la PWA.
            return (new UsuarioRegistroResource($e->usuario))->response()->setStatusCode(201);
        }

        return (new UsuarioRegistroResource($usuario))->response()->setStatusCode($creado ? 201 : 200);
    }
}
