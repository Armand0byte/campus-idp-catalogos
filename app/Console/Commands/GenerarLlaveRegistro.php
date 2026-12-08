<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerarLlaveRegistro extends Command
{
    protected $signature = 'usuarios:llave-registro';

    protected $description = 'Genera una llave para que Registro Académico dé de alta estudiantes (INT-01) y su hash SHA-256';

    public function handle(): int
    {
        $llave = bin2hex(random_bytes(32));
        $this->line('X-API-Key: '.$llave);
        $this->line('Hash para INTEGRACION_REGISTRO_LLAVES_SHA256: '.hash('sha256', $llave));

        return self::SUCCESS;
    }
}
