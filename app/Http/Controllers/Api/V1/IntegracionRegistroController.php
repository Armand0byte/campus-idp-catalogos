<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ActivacionNoEnviadaException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integraciones\AltaEstudianteRegistroRequest;
use App\Http\Resources\EstudianteRegistroResource;
use App\Services\IntegracionRegistroService;
use App\Support\ActorBitacora;
use Illuminate\Http\JsonResponse;

/**
 * INT-01: altas de estudiantes que envía el backend de Registro Académico.
 */
class IntegracionRegistroController extends Controller
{
    public function __construct(private readonly IntegracionRegistroService $service) {}

    /**
     * 201 si la cuenta se creó (PENDIENTE, con correo de activación) y 200 si ya existía con el mismo código y correo.
     */
    public function altaEstudiante(AltaEstudianteRegistroRequest $request): JsonResponse
    {
        $datos = $request->validated();

        try {
            [$usuario, $creado] = $this->service->altaEstudiante(
                [
                    'codigo' => $datos['codigo'],
                    'nombres' => $datos['nombres'],
                    'apellidos' => $datos['apellidos'],
                    'correo' => $datos['correo'],
                    'unidad_id' => $datos['unidad_id'] ?? null,
                ],
                ActorBitacora::integracion('REGISTRO', $request),
            );
        } catch (ActivacionNoEnviadaException $e) {
            // La cuenta se creó; el correo lo reenvía un administrador desde la PWA.
            return (new EstudianteRegistroResource($e->usuario))->response()->setStatusCode(201);
        }

        return (new EstudianteRegistroResource($usuario))->response()->setStatusCode($creado ? 201 : 200);
    }
}
