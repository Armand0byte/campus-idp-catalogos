<?php

namespace App\Clients\Catalogos;

/**
 * INT-04: consulta al módulo de Catálogos las unidades académicas a las que puede pertenecer un usuario.
 * Dos implementaciones, elegidas con USUARIOS_CATALOGOS_DRIVER: LOCAL (misma aplicación) o HTTP (API con X-API-Key).
 */
interface ClienteCatalogos
{
    /**
     * Facultades activas indexadas por su id (UUID).
     *
     * @return array<string, array{codigo: string, nombre: string}>
     *
     * @throws CatalogosNoDisponiblesException si Catálogos no responde o responde con error.
     */
    public function facultadesActivas(): array;
}
