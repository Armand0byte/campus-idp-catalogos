<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class ContrasenaRestablecida
{
    use Dispatchable;

    public function __construct(
        public readonly string $usuarioId,
        public readonly string $motivo = 'RECUPERACION_CLAVE'
    ) {}
}
