<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegistrarCarreraCatalogo extends Command
{
    protected $signature = 'catalogos:carrera {codigo} {--nombre=} {--unidad=} {--desasociar}';

    protected $description = 'Registra una carrera y la asocia o desasocia de una escuela';

    public function handle(): int
    {
        $codigo = strtoupper(trim((string) $this->argument('codigo')));
        if (! preg_match('/^[A-Z0-9_-]{1,50}$/', $codigo)) {
            $this->error('El código de carrera debe contener de 1 a 50 letras, números, guiones o guiones bajos.');

            return self::FAILURE;
        }

        $carrera = DB::table('carreras')->where('codigo', $codigo)->first();
        $unidadId = $this->option('unidad') === null ? null : trim((string) $this->option('unidad'));
        if ($this->option('desasociar')) {
            if ($carrera === null || $unidadId === null || ! Str::isUuid($unidadId)) {
                $this->error('Para desasociar, indica una carrera existente y --unidad con el UUID de una escuela.');

                return self::FAILURE;
            }
            if (! DB::table('unidades_organizativas')->where('id', $unidadId)->where('tipo', 'ESCUELA')->exists()) {
                $this->error('La unidad indicada no es una escuela del catálogo.');

                return self::FAILURE;
            }

            DB::table('carrera_unidades')->where('carrera_id', $carrera->id)->where('unidad_id', $unidadId)->delete();
            $this->info("Carrera {$codigo} desasociada de la escuela.");

            return self::SUCCESS;
        }

        $nombre = trim((string) $this->option('nombre'));
        if ($nombre === '' && $carrera === null) {
            $this->error('Indica --nombre para registrar una carrera nueva.');

            return self::FAILURE;
        }
        if ($nombre !== '' && mb_strlen($nombre) > 255) {
            $this->error('El nombre de la carrera no puede superar 255 caracteres.');

            return self::FAILURE;
        }

        if ($unidadId !== null) {
            if (! Str::isUuid($unidadId)
                || ! DB::table('unidades_organizativas')->where('id', $unidadId)
                    ->where('tipo', 'ESCUELA')->where('estado', 'ACTIVO')->exists()) {
                $this->error('--unidad debe ser el UUID de una escuela activa.');

                return self::FAILURE;
            }
        }

        DB::transaction(function () use ($codigo, $nombre, $carrera, $unidadId): void {
            DB::table('carreras')->upsert([[
                'id' => $carrera->id ?? (string) Str::uuid(),
                'codigo' => $codigo,
                'nombre' => $nombre !== '' ? $nombre : $carrera->nombre,
                'estado' => 'ACTIVO',
                'created_at' => $carrera->created_at ?? now(),
                'updated_at' => now(),
            ]], ['codigo'], ['nombre', 'estado', 'updated_at']);

            if ($unidadId !== null) {
                $carreraId = DB::table('carreras')->where('codigo', $codigo)->value('id');
                DB::table('carrera_unidades')->insertOrIgnore([
                    'carrera_id' => $carreraId,
                    'unidad_id' => $unidadId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->info("Carrera {$codigo} guardada.");

        return self::SUCCESS;
    }
}
