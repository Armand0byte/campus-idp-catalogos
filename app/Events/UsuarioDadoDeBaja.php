<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * CU-06: se emite tras confirmar la baja. El módulo de autenticación lo escucha para revocar
 * las sesiones y los tokens vigentes del usuario.
 */
class UsuarioDadoDeBaja
{
    use Dispatchable;

    public function __construct(
        public readonly string $usuarioId,
        public readonly ?string $motivo = null
    ) {}
}
