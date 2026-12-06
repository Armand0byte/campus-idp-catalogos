<?php

namespace App\Console\Commands;

use App\Models\Facultad;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;

class ImportarCatalogos extends Command
{
    protected $signature = 'catalogos:importar {archivo? : JSON normalizado o JSON comprimido con gzip}';

    protected $description = 'Importa planes y materias del catálogo académico sin modificar las asignaciones por escuela';

    public function handle(): int
    {
        try {
            $archivo = $this->argument('archivo') ?? database_path('data/catalogos-eisi.json');
            if (! is_file($archivo) || ! is_readable($archivo)) {
                throw new InvalidArgumentException('No se pudo leer el archivo del catálogo.');
            }

            $contenido = file_get_contents($archivo);
            if (str_ends_with(strtolower($archivo), '.gz') && $contenido !== false) {
                $contenido = @gzdecode($contenido);
            }
            if ($contenido === false) {
                throw new InvalidArgumentException('No se pudo leer o descomprimir el catálogo.');
            }

            $catalogo = json_decode($contenido, true, flags: JSON_THROW_ON_ERROR);
            $this->validar($catalogo);

            DB::transaction(function () use ($catalogo): void {
                $facultades = [];
                foreach ($catalogo['planes'] as $plan) {
                    $nombre = $plan['facultad'];
                    $facultad = $facultades[$nombre] ??= Facultad::firstOrCreate(
                        ['codigo' => strtoupper(Str::slug($nombre))],
                        ['nombre' => $nombre, 'estado' => 'ACTIVO'],
                    );

                    $id = $plan['id'];
                    unset($plan['id'], $plan['facultad']);
                    DB::table('planes_estudio')->updateOrInsert(['id' => $id], ['facultad_id' => $facultad->id, ...$plan]);
                }

                foreach (array_chunk(array_column($catalogo['planes'], 'id'), 500) as $planes) {
                    DB::table('materias_plan')->whereIn('plan_id', $planes)->delete();
                }
                foreach (array_chunk($catalogo['materias'], 500) as $materias) {
                    DB::table('materias_plan')->insert($materias);
                }
            }, 3);
        } catch (JsonException|InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Importados %d planes y %d filas de materias.', count($catalogo['planes']), count($catalogo['materias'])));

        return self::SUCCESS;
    }

    private function validar(mixed $catalogo): void
    {
        if (! is_array($catalogo) || ! isset($catalogo['planes'], $catalogo['materias'])
            || ! is_array($catalogo['planes']) || ! is_array($catalogo['materias']) || $catalogo['planes'] === []) {
            throw new InvalidArgumentException('Se requiere un JSON con las listas planes y materias.');
        }

        $planes = [];
        foreach ($catalogo['planes'] as $plan) {
            $id = $plan['id'] ?? null;
            if (! is_int($id) || $id < 1 || isset($planes[$id]) || empty($plan['facultad'])) {
                throw new InvalidArgumentException('Los planes requieren ID positivo único y facultad.');
            }
            $planes[$id] = true;
        }

        foreach ($catalogo['materias'] as $materia) {
            $ciclo = $materia['ciclo'] ?? null;
            if (! isset($planes[$materia['plan_id'] ?? 0]) || ! is_int($ciclo) || $ciclo < 0 || $ciclo > 32767
                || empty($materia['codigo']) || empty($materia['nombre'])) {
                throw new InvalidArgumentException('Cada materia requiere plan existente, código, nombre y ciclo válido.');
            }
        }
    }
}
