<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerarLlaveCatalogos extends Command
{
    protected $signature = 'catalogos:llave';

    protected $description = 'Genera una llave de consulta de catálogos y su hash SHA-256';

    public function handle(): int
    {
        $llave = bin2hex(random_bytes(32));
        $this->line('X-API-Key: '.$llave);
        $this->line('Hash para CATALOGOS_LLAVES_SHA256: '.hash('sha256', $llave));

        return self::SUCCESS;
    }
}
