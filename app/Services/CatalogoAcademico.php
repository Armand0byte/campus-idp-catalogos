<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CatalogoAcademico
{
    public function unidades(?string $tipo, ?string $unidadPadreId): Builder
    {
        $query = DB::table('unidades_organizativas')
            ->select('id', 'codigo', 'nombre', 'tipo', 'unidad_padre_id', 'estado')
            ->where('estado', 'ACTIVO');

        if ($tipo !== null) {
            $query->where('tipo', strtoupper($tipo));
        }
        if ($unidadPadreId !== null) {
            $query->where('unidad_padre_id', $unidadPadreId);
        }

        return $query->orderBy('nombre')->orderBy('codigo');
    }

    public function carreras(?string $unidadId): Builder
    {
        $query = DB::table('carreras as c')
            ->select('c.id', 'c.codigo', 'c.nombre', 'c.estado')
            ->where('c.estado', 'ACTIVO');

        if ($unidadId !== null) {
            $query->whereExists(function ($relacion) use ($unidadId): void {
                $relacion->selectRaw('1')
                    ->from('carrera_unidades as cu')
                    ->join('unidades_organizativas as u', 'u.id', '=', 'cu.unidad_id')
                    ->whereColumn('cu.carrera_id', 'c.id')
                    ->where('cu.unidad_id', $unidadId)
                    ->where('u.estado', 'ACTIVO');
            });
        }

        return $query->orderBy('c.nombre')->orderBy('c.codigo');
    }

    public function carreraExiste(string $id): bool
    {
        return DB::table('carreras')->where('id', $id)->where('estado', 'ACTIVO')->exists();
    }

    public function planesDeCarrera(string $carreraId): Builder
    {
        return DB::table('planes_estudio')
            ->select(
                'id as plan_id',
                'carrera_id',
                'codigo_carrera',
                'carrera',
                'anio',
                'modalidad',
                'grado',
                'tipo_titulo',
                'calidad',
                'advertencias',
            )
            ->where('carrera_id', $carreraId)
            ->orderByDesc('anio')
            ->orderBy('id');
    }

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
