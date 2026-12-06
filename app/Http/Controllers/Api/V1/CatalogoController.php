<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CatalogoAcademico;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CatalogoController extends Controller
{
    private const FILTROS = [
        'ciclo' => ['sometimes', 'in:par,impar,todos'],
        'pagina' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
    ];

    public function __construct(private readonly CatalogoAcademico $catalogo) {}

    public function facultades(Request $request): JsonResponse
    {
        return $this->listado($request, $this->catalogo->facultades());
    }

    public function escuelas(Request $request): JsonResponse
    {
        return $this->listado($request, $this->catalogo->escuelas());
    }

    public function plan(string $codigo): JsonResponse
    {
        $plan = $this->catalogo->planDeEscuela($codigo);

        return $plan ? response()->json(['data' => $plan]) : $this->escuelaNoEncontrada();
    }

    public function materias(Request $request, string $codigo): JsonResponse
    {
        $filtros = Validator::make($request->query(), self::FILTROS);
        if ($filtros->fails()) {
            return $this->errorFiltros($filtros->errors()->toArray());
        }

        $plan = $this->catalogo->planDeEscuela($codigo);
        if (! $plan) {
            return $this->escuelaNoEncontrada();
        }

        $params = $filtros->validated();
        $ciclo = $params['ciclo'] ?? 'todos';
        $materias = $this->catalogo->materias($plan->plan_id, $ciclo);

        return response()->json([
            'plan' => $plan,
            'ciclo' => $ciclo,
            ...$this->pagina($materias, $params),
        ]);
    }

    public function vista(Request $request): View
    {
        $consultaLocal = app()->isLocal()
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && ! $request->headers->has('X-Forwarded-For');
        abort_unless(config('catalogos.demo') || $consultaLocal, 404);

        $filtros = Validator::make($request->query(), [
            'escuela' => ['sometimes', 'string', 'max:50'],
            'ciclo' => self::FILTROS['ciclo'],
            'pagina' => self::FILTROS['pagina'],
        ])->validate();

        $escuelas = $this->catalogo->escuelas()->get();
        $codigo = $filtros['escuela'] ?? $escuelas->first()?->codigo;
        $plan = $codigo ? $this->catalogo->planDeEscuela($codigo) : null;
        $ciclo = $filtros['ciclo'] ?? 'impar';
        $materias = $plan ? $this->catalogo->materias($plan->plan_id, $ciclo)
            ->paginate(25, ['*'], 'pagina', (int) ($filtros['pagina'] ?? 1)) : null;

        return view('catalogos.index', compact('escuelas', 'codigo', 'plan', 'ciclo', 'materias'));
    }

    private function listado(Request $request, Builder $query): JsonResponse
    {
        $filtros = Validator::make($request->query(), array_intersect_key(self::FILTROS, ['pagina' => true, 'por_pagina' => true]));

        return $filtros->fails()
            ? $this->errorFiltros($filtros->errors()->toArray())
            : response()->json($this->pagina($query, $filtros->validated()));
    }

    private function pagina(Builder $query, array $params): array
    {
        $pagina = $query->paginate((int) ($params['por_pagina'] ?? 25), ['*'], 'pagina', (int) ($params['pagina'] ?? 1));

        return [
            'data' => $pagina->items(),
            'meta' => [
                'pagina' => $pagina->currentPage(),
                'por_pagina' => $pagina->perPage(),
                'ultima_pagina' => $pagina->lastPage(),
                'total' => $pagina->total(),
            ],
        ];
    }

    private function escuelaNoEncontrada(): JsonResponse
    {
        return response()->json([
            'error_code' => 'ERR_ESCUELA_NO_ENCONTRADA',
            'mensaje' => 'No se encontró una escuela activa con ese código.',
        ], 404);
    }

    private function errorFiltros(array $detalle): JsonResponse
    {
        return response()->json([
            'error_code' => 'ERR_VALIDACION',
            'mensaje' => 'Revisa los filtros de la consulta.',
            'detalle' => $detalle,
        ], 422);
    }
}
