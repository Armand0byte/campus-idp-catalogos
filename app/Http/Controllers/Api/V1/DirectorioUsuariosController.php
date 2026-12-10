<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integraciones\ListarDirectorioRequest;
use App\Http\Resources\UsuarioDirectorioResource;
use App\Services\UsuarioService;
use Illuminate\Http\JsonResponse;

/**
 * Directorio de usuarios de solo lectura para los backends de los sistemas del campus (llave X-API-Key).
 * Con él llenan sus listas (docentes, estudiantes, buzones) y enlazan sus registros con el id del IdP.
 */
class DirectorioUsuariosController extends Controller
{
    public function __construct(private readonly UsuarioService $service) {}

    public function listar(ListarDirectorioRequest $request): JsonResponse
    {
        $pagina = $this->service->listar([...$request->validated(), 'orden' => 'nombre']);

        return response()->json([
            'data' => UsuarioDirectorioResource::collection($pagina->items())->resolve($request),
            'meta' => [
                'page' => $pagina->currentPage(),
                'per_page' => $pagina->perPage(),
                'total' => $pagina->total(),
                'last_page' => $pagina->lastPage(),
            ],
        ]);
    }

    public function mostrar(string $id): UsuarioDirectorioResource
    {
        return new UsuarioDirectorioResource($this->service->obtener($id));
    }
}
