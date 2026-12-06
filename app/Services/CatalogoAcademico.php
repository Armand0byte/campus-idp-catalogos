<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CatalogoAcademico
{
    public function facultades(): Builder
    {
        return DB::table('facultades')->select('id', 'codigo', 'nombre', 'estado')
            ->where('estado', 'ACTIVO')->orderBy('nombre')->orderBy('codigo');
    }

    public function escuelas(): Builder
    {
        return DB::table('escuelas as e')
            ->join('planes_estudio as p', 'p.id', '=', 'e.plan_id')
            ->join('facultades as f', 'f.id', '=', 'p.facultad_id')
            ->where('e.estado', 'ACTIVO')->where('f.estado', 'ACTIVO')
            ->select('e.codigo', 'e.nombre', 'e.plan_id', 'f.codigo as facultad_codigo', 'f.nombre as facultad')
            ->orderBy('e.nombre')->orderBy('e.codigo');
    }

    public function planDeEscuela(string $codigo): ?object
    {
        return $this->escuelas()->where('e.codigo', strtoupper($codigo))
            ->select('e.codigo as escuela_codigo', 'e.nombre as escuela', 'f.codigo as facultad_codigo', 'f.nombre as facultad',
                'p.id as plan_id', 'p.codigo_carrera', 'p.carrera', 'p.anio', 'p.modalidad', 'p.grado', 'p.tipo_titulo', 'p.calidad', 'p.advertencias')
            ->first();
    }

    public function materias(int $plan, string $ciclo): Builder
    {
        $query = DB::table('materias_plan')->where('plan_id', $plan)
            ->select('id_materia', 'codigo', 'nombre', 'ciclo', 'uv', 'tipo', 'prerrequisitos', 'correquisitos', 'uv_aprobadas_requeridas');

        if ($ciclo !== 'todos') {
            $query->where('ciclo', '>', 0)->where('ciclo', '<>', 100)
                ->whereRaw('ciclo % 2 = ?', [$ciclo === 'par' ? 0 : 1]);
        }

        return $query->orderBy('ciclo')->orderBy('codigo')->orderBy('id');
    }
}
