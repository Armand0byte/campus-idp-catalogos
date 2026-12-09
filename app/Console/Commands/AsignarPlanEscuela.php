<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AsignarPlanEscuela extends Command
{
    protected $signature = 'catalogos:escuela {codigo} {--nombre=} {--plan=} {--inactivar}';

    protected $description = 'Registra una escuela con un plan activo de consulta o inactiva su acceso';

    public function handle(): int
    {
        $codigo = strtoupper(trim((string) $this->argument('codigo')));
        if (! preg_match('/^[A-Z0-9_-]{1,50}$/', $codigo)) {
            $this->error('El código de escuela debe contener de 1 a 50 letras, números, guiones o guiones bajos.');

            return self::FAILURE;
        }

        if ($this->option('inactivar')) {
            $actualizada = DB::transaction(function () use ($codigo): int {
                $actualizada = DB::table('escuelas')->where('codigo', $codigo)->update(['estado' => 'INACTIVO']);
                if ($actualizada > 0) {
                    DB::table('unidades_organizativas')->where('tipo', 'ESCUELA')
                        ->where('codigo', $codigo)->update(['estado' => 'INACTIVO', 'updated_at' => now()]);
                }

                return $actualizada;
            });
            if ($actualizada === 0) {
                $this->error('La escuela indicada no existe.');

                return self::FAILURE;
            }

            $this->info("Escuela {$codigo} inactivada.");

            return self::SUCCESS;
        }

        $nombre = trim((string) $this->option('nombre'));
        $plan = filter_var($this->option('plan'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($nombre === '' || mb_strlen($nombre) > 160 || $plan === false) {
            $this->error('Indica --nombre y --plan con el ID numérico del plan importado.');

            return self::FAILURE;
        }

        if (! DB::table('materias_plan')->where('plan_id', $plan)->exists()) {
            $this->error('El plan indicado no está importado o no tiene materias.');

            return self::FAILURE;
        }

        $relacion = DB::table('planes_estudio as p')
            ->join('facultades as f', 'f.id', '=', 'p.facultad_id')
            ->where('p.id', $plan)
            ->select('p.carrera_id', 'f.codigo as facultad_codigo', 'f.nombre as facultad_nombre', 'f.estado as facultad_estado')
            ->first();
        if ($relacion === null || $relacion->carrera_id === null) {
            $this->error('El plan no tiene una carrera asociada en el catálogo.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($codigo, $nombre, $plan, $relacion): void {
            DB::table('escuelas')->upsert([
                ['codigo' => $codigo, 'nombre' => $nombre, 'plan_id' => $plan, 'estado' => 'ACTIVO'],
            ], ['codigo'], ['nombre', 'plan_id', 'estado']);

            DB::table('unidades_organizativas')->upsert([[
                'id' => (string) Str::uuid(),
                'codigo' => $relacion->facultad_codigo,
                'nombre' => $relacion->facultad_nombre,
                'tipo' => 'FACULTAD',
                'estado' => $relacion->facultad_estado,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['tipo', 'codigo'], ['nombre', 'estado', 'updated_at']);
            $facultadId = DB::table('unidades_organizativas')->where('tipo', 'FACULTAD')
                ->where('codigo', $relacion->facultad_codigo)->value('id');

            DB::table('unidades_organizativas')->upsert([[
                'id' => (string) Str::uuid(),
                'codigo' => $codigo,
                'nombre' => $nombre,
                'tipo' => 'ESCUELA',
                'unidad_padre_id' => $facultadId,
                'estado' => 'ACTIVO',
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['tipo', 'codigo'], ['nombre', 'unidad_padre_id', 'estado', 'updated_at']);
            $escuelaId = DB::table('unidades_organizativas')->where('tipo', 'ESCUELA')
                ->where('codigo', $codigo)->value('id');

            DB::table('carrera_unidades')->insertOrIgnore([
                'carrera_id' => $relacion->carrera_id,
                'unidad_id' => $escuelaId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->info("Escuela {$codigo} asociada al plan {$plan}.");

        return self::SUCCESS;
    }
}
