<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Salida común de crear-cliente y rotar: la llave se muestra una vez y nunca se puede volver a consultar.
 */
final class MostrarLlave
{
    public static function en(Command $comando, string $codigo, string $nombre, array $permisos, string $llave): void
    {
        $comando->info("Sistema {$codigo} ({$nombre}) · permisos: ".implode(', ', $permisos));
        $comando->line('X-API-Key: '.$llave);
        $comando->warn('Copia la llave ahora: el servidor solo guarda su hash y no se puede volver a mostrar.');
        $comando->warn('Entrégala por mensaje privado a un responsable del grupo. Nunca la subas a git ni a un frontend.');
    }
}
