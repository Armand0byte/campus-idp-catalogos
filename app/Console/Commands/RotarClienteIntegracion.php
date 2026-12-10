<?php

namespace App\Console\Commands;

use App\Models\ClienteIntegracion;
use Illuminate\Console\Command;

class RotarClienteIntegracion extends Command
{
    protected $signature = 'integraciones:rotar {codigo : Código del sistema}';

    protected $description = 'Genera una llave nueva para un sistema (la anterior deja de funcionar) y lo reactiva';

    public function handle(): int
    {
        $cliente = ClienteIntegracion::where('codigo', strtoupper(trim((string) $this->argument('codigo'))))->first();
        if (! $cliente) {
            $this->error('No existe ese sistema. Revisa los códigos con integraciones:listar.');

            return self::FAILURE;
        }

        $llave = ClienteIntegracion::generarLlave();
        $cliente->update(['llave_sha256' => ClienteIntegracion::hashLlave($llave), 'activo' => true]);

        MostrarLlave::en($this, $cliente->codigo, $cliente->nombre, $cliente->permisos, $llave);

        return self::SUCCESS;
    }
}
