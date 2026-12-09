<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ActivacionNoEnviadaException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Usuarios\ActualizarRolesRequest;
use App\Http\Requests\Usuarios\AltaUsuarioRequest;
use App\Http\Requests\Usuarios\BajaUsuarioRequest;
use App\Http\Requests\Usuarios\ListarUsuariosRequest;
use App\Http\Resources\UsuarioResource;
use App\Services\UnidadesAcademicasService;
use App\Services\UsuarioService;
use App\Support\ActorBitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gestión de usuarios (Estudiante B): listado, CU-04 alta individual, CU-06 baja y CU-07 roles.
 */
class UsuarioController extends Controller
{
    public function __construct(private readonly UsuarioService $service) {}

    public function listar(ListarUsuariosRequest $request): JsonResponse
    {
        $pagina = $this->service->listar($request->validated());

        return response()->json([
            'data' => UsuarioResource::collection($pagina->items())->resolve($request),
            'meta' => [
                'page' => $pagina->currentPage(),
                'per_page' => $pagina->perPage(),
                'total' => $pagina->total(),
                'last_page' => $pagina->lastPage(),
            ],
        ]);
    }

    /**
     * Catálogo de roles para las casillas del formulario y el filtro del listado.
     */
    public function roles(): JsonResponse
    {
        return response()->json([
            'data' => $this->service->catalogoRoles()
                ->map(fn ($rol) => $rol->only(['codigo', 'nombre', 'ambito', 'descripcion']))
                ->values(),
        ]);
    }

    /**
     * INT-04: facultades activas para el selector de unidad del formulario de alta.
     */
    public function unidades(UnidadesAcademicasService $unidades): JsonResponse
    {
        return response()->json(['data' => $unidades->listar()]);
    }

    public function mostrar(string $id): UsuarioResource
    {
        return new UsuarioResource($this->service->obtener($id));
    }

    public function crear(AltaUsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();

        try {
            $usuario = $this->service->darDeAlta(
                [
                    'codigo' => $datos['codigo'],
                    'nombres' => $datos['nombres'],
                    'apellidos' => $datos['apellidos'],
                    'correo' => $datos['correo'],
                    'unidad_id' => $datos['unidad_id'] ?? null,
                ],
                $datos['roles'],
                $this->actor($request),
            );
        } catch (ActivacionNoEnviadaException $e) {
            // La cuenta existe: 201 igualmente, con el aviso para reenviar la activación. Se arma a mano porque
            // additional() envolvería el recurso en `data`, y UsuarioResumen va en la raíz.
            return response()->json([
                ...(new UsuarioResource($e->usuario))->resolve($request),
                'aviso' => $e->getMessage(),
            ], 201);
        }

        return (new UsuarioResource($usuario))->response()->setStatusCode(201);
    }

    /**
     * CU-04: reenvía el enlace de activación a una cuenta PENDIENTE.
     */
    public function reenviarActivacion(Request $request, string $id): JsonResponse
    {
        $usuario = $this->service->reenviarActivacion($id, $this->actor($request));

        return response()->json([
            ...(new UsuarioResource($usuario))->resolve($request),
            'mensaje' => 'Se envió un nuevo enlace de activación; el anterior dejó de ser válido.',
        ]);
    }

    public function actualizarRoles(ActualizarRolesRequest $request, string $id): UsuarioResource
    {
        return new UsuarioResource(
            $this->service->actualizarRoles($id, $request->validated('roles'), $this->actor($request))
        );
    }

    public function darDeBaja(BajaUsuarioRequest $request, string $id): UsuarioResource
    {
        return new UsuarioResource(
            $this->service->darDeBaja($id, $request->validated('motivo'), $this->actor($request))
        );
    }

    private function actor(Request $request): ActorBitacora
    {
        return ActorBitacora::usuario($request->user()->id, $request);
    }
}
