<?php

namespace App\Clients\Catalogos;

use App\Services\CatalogoAcademico;
use Throwable;

/**
 * Catálogos desplegado en la misma aplicación: usa el mismo servicio que la API pública de Catálogos.
 */
class ClienteCatalogosLocal implements ClienteCatalogos
{
    public function __construct(private readonly CatalogoAcademico $catalogo) {}

    public function facultadesActivas(): array
    {
        try {
            return $this->catalogo->facultades()->get()
                ->mapWithKeys(fn (object $f) => [(string) $f->id => ['codigo' => $f->codigo, 'nombre' => $f->nombre]])
                ->all();
        } catch (Throwable $e) {
            throw new CatalogosNoDisponiblesException('No se pudo consultar el catálogo local.', previous: $e);
        }
    }
}
