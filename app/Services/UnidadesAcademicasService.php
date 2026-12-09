<?php

namespace App\Services;

use App\Clients\Catalogos\CatalogosNoDisponiblesException;
use App\Clients\Catalogos\ClienteCatalogos;
use App\Exceptions\GestionUsuarioException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * INT-04: valida que el `unidad_id` de un usuario sea una facultad activa del catálogo.
 *
 * La lista se guarda en caché unos minutos, así que una carga CSV consulta Catálogos una sola vez.
 * Si Catálogos no responde, se rechaza el alta (503) en lugar de guardar una unidad sin validar.
 */
class UnidadesAcademicasService
{
    /** Tras un fallo, todas las peticiones responden 503 de inmediato durante este tiempo. */
    private const ESPERA_TRAS_FALLO_SEGUNDOS = 30;

    /**
     * Recibe el contenedor y no el cliente: así un USUARIOS_CATALOGOS_DRIVER mal escrito solo afecta
     * a las altas con unidad y no a todos los endpoints de usuarios.
     */
    public function __construct(private readonly Container $app) {}

    public function asegurarUnidadActiva(?string $unidadId): void
    {
        if ($unidadId === null) {
            return;
        }

        if (! array_key_exists(strtolower($unidadId), $this->facultades())) {
            throw GestionUsuarioException::unidadInexistente();
        }
    }

    /**
     * Facultades activas para elegir la unidad de un usuario en la PWA, ordenadas por nombre.
     * La PWA no puede consultar Catálogos directamente: su llave solo vive en el servidor.
     *
     * @return list<array{id: string, codigo: string, nombre: string}>
     */
    public function listar(): array
    {
        $lista = [];
        foreach ($this->facultades() as $id => $facultad) {
            $lista[] = ['id' => $id, ...$facultad];
        }
        usort($lista, fn (array $a, array $b) => strcmp($a['nombre'], $b['nombre']));

        return $lista;
    }

    /**
     * @return array<string, array{codigo: string, nombre: string}>
     */
    private function facultades(): array
    {
        $clave = $this->claveCache();

        if (Cache::has("{$clave}:caido")) {
            throw GestionUsuarioException::catalogosNoDisponibles();
        }

        $lista = Cache::get($clave);
        if (is_array($lista) && $lista !== []) {
            return $lista;
        }

        try {
            $lista = array_change_key_case($this->app->make(ClienteCatalogos::class)->facultadesActivas(), CASE_LOWER);
        } catch (CatalogosNoDisponiblesException|InvalidArgumentException $e) {
            Cache::put("{$clave}:caido", true, self::ESPERA_TRAS_FALLO_SEGUNDOS);
            Log::warning('INT-04: Catálogos no disponible al validar la unidad de un usuario.', ['excepcion' => $e]);

            throw GestionUsuarioException::catalogosNoDisponibles();
        }

        // Una lista vacía no se guarda: puede ser un catálogo recién instalado y no debe fijarse por minutos.
        if ($lista !== []) {
            Cache::put($clave, $lista, (int) config('usuarios.catalogos.cache_segundos'));
        }

        return $lista;
    }

    /**
     * Una clave por fuente: al cambiar de driver o de URL no se reutiliza la lista de la anterior.
     */
    private function claveCache(): string
    {
        $cfg = config('usuarios.catalogos');

        return 'usuarios:catalogos:facultades:'.md5($cfg['driver'].'|'.$cfg['url']);
    }
}
