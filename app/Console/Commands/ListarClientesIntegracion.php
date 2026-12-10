<?php

namespace App\Console\Commands;

use App\Models\ClienteIntegracion;
use Illuminate\Console\Command;

class ListarClientesIntegracion extends Command
{
    protected $signature = 'integraciones:listar';

    protected $description = 'Lista los sistemas con llave de integración (sin mostrar las llaves)';

    public function handle(): int
    {
        $clientes = ClienteIntegracion::orderBy('codigo')->get();
        if ($clientes->isEmpty()) {
            $this->info('Todavía no hay sistemas. Crea uno con integraciones:crear-cliente G04 "Biblioteca".');

            return self::SUCCESS;
        }

        $this->table(
            ['Código', 'Nombre', 'Permisos', 'Activo', 'Último uso'],
            $clientes->map(fn (ClienteIntegracion $c) => [
                $c->codigo,
                $c->nombre,
                implode(', ', $c->permisos),
                $c->activo ? 'sí' : 'NO',
                $c->ultimo_uso_en?->toDateTimeString() ?? 'nunca',
            ]),
        );

        return self::SUCCESS;
    }
}
