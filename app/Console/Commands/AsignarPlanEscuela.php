<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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
            if (DB::table('escuelas')->where('codigo', $codigo)->update(['estado' => 'INACTIVO']) === 0) {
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

        DB::table('escuelas')->upsert([
            ['codigo' => $codigo, 'nombre' => $nombre, 'plan_id' => $plan, 'estado' => 'ACTIVO'],
        ], ['codigo'], ['nombre', 'plan_id', 'estado']);

        $this->info("Escuela {$codigo} asociada al plan {$plan}.");

        return self::SUCCESS;
    }
}
