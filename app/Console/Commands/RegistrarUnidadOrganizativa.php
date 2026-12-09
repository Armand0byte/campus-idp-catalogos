<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegistrarUnidadOrganizativa extends Command
{
    protected $signature = 'catalogos:unidad {codigo} {--tipo=} {--nombre=} {--padre=} {--raiz} {--inactivar}';

    protected $description = 'Registra, actualiza o inactiva una unidad organizativa del catálogo';

    public function handle(): int
    {
        $codigo = strtoupper(trim((string) $this->argument('codigo')));
        $tipo = strtoupper(trim((string) $this->option('tipo')));
        if (! preg_match('/^[A-Z0-9_-]{1,50}$/', $codigo)
            || ! preg_match('/^[A-Z][A-Z0-9_]{0,39}$/', $tipo)
            || in_array($tipo, ['FACULTAD', 'ESCUELA'], true)) {
            $this->error('Indica un código y tipo válidos. FACULTAD y ESCUELA se gestionan con sus comandos existentes.');

            return self::FAILURE;
        }

        $unidad = DB::table('unidades_organizativas')->where('tipo', $tipo)->where('codigo', $codigo)->first();
        if ($this->option('inactivar')) {
            if ($unidad === null) {
                $this->error('La unidad indicada no existe.');

                return self::FAILURE;
            }
            if ($this->tieneDescendientesActivos((string) $unidad->id)) {
                $this->error('Inactiva primero las unidades descendientes activas.');

                return self::FAILURE;
            }

            DB::table('unidades_organizativas')->where('id', $unidad->id)
                ->update(['estado' => 'INACTIVO', 'updated_at' => now()]);
            $this->info("Unidad {$tipo}/{$codigo} inactivada.");

            return self::SUCCESS;
        }

        $nombre = trim((string) $this->option('nombre'));
        if ($nombre === '' || mb_strlen($nombre) > 160 || ($this->option('raiz') && $this->option('padre'))) {
            $this->error('Indica --nombre (máximo 160 caracteres) y usa --padre o --raiz, no ambos.');

            return self::FAILURE;
        }

        $padreId = $this->option('raiz')
            ? null
            : ($this->option('padre') !== null
                ? trim((string) $this->option('padre'))
                : ($unidad->unidad_padre_id ?? null));
        if ($padreId !== null) {
            if (! Str::isUuid($padreId)) {
                $this->error('--padre debe ser el UUID de una unidad activa.');

                return self::FAILURE;
            }

            $padre = DB::table('unidades_organizativas')->where('id', $padreId)->where('estado', 'ACTIVO')->first();
            if ($padre === null || ! $this->jerarquiaValida($padreId, $unidad?->id)) {
                $this->error('La unidad superior no existe, está inactiva o produciría un ciclo.');

                return self::FAILURE;
            }
        }

        DB::table('unidades_organizativas')->upsert([[
            'id' => $unidad->id ?? (string) Str::uuid(),
            'codigo' => $codigo,
            'nombre' => $nombre,
            'tipo' => $tipo,
            'unidad_padre_id' => $padreId,
            'estado' => 'ACTIVO',
            'created_at' => $unidad->created_at ?? now(),
            'updated_at' => now(),
        ]], ['tipo', 'codigo'], ['nombre', 'unidad_padre_id', 'estado', 'updated_at']);

        $this->info("Unidad {$tipo}/{$codigo} guardada.");

        return self::SUCCESS;
    }

    private function jerarquiaValida(string $padreId, ?string $unidadId): bool
    {
        $visitados = [];
        $actualId = $padreId;
        while ($actualId !== null) {
            if ($actualId === $unidadId || isset($visitados[$actualId])) {
                return false;
            }
            $visitados[$actualId] = true;
            $actualId = DB::table('unidades_organizativas')->where('id', $actualId)->value('unidad_padre_id');
        }

        return true;
    }

    private function tieneDescendientesActivos(string $unidadId): bool
    {
        $visitados = [$unidadId => true];
        $nivel = [$unidadId];
        while ($nivel !== []) {
            $hijos = DB::table('unidades_organizativas')->whereIn('unidad_padre_id', $nivel)
                ->get(['id', 'estado']);
            $siguienteNivel = [];
            foreach ($hijos as $hijo) {
                if ($hijo->estado === 'ACTIVO') {
                    return true;
                }

                $id = (string) $hijo->id;
                if (! isset($visitados[$id])) {
                    $visitados[$id] = true;
                    $siguienteNivel[] = $id;
                }
            }
            $nivel = $siguienteNivel;
        }

        return false;
    }
}
