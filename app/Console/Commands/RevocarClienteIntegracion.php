<?php

namespace App\Console\Commands;

use App\Models\ClienteIntegracion;
use Illuminate\Console\Command;

class RevocarClienteIntegracion extends Command
{
    protected $signature = 'integraciones:revocar {codigo : Código del sistema}';

    protected $description = 'Desactiva la llave de un sistema sin afectar a los demás (se reactiva con integraciones:rotar)';

    public function handle(): int
    {
        $cliente = ClienteIntegracion::where('codigo', strtoupper(trim((string) $this->argument('codigo'))))->first();
        if (! $cliente) {
            $this->error('No existe ese sistema. Revisa los códigos con integraciones:listar.');

            return self::FAILURE;
        }

        $cliente->update(['activo' => false]);
        $this->info("La llave de {$cliente->codigo} quedó desactivada. Sus peticiones responden 401.");

        return self::SUCCESS;
    }
}
