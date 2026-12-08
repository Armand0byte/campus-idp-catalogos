<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * CU-07: se emite tras confirmar un cambio de roles. El módulo de autenticación lo escucha para
 * que los tokens emitidos con los roles anteriores dejen de valer.
 */
class RolesUsuarioActualizados
{
    use Dispatchable;

    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public readonly string $usuarioId,
        public readonly array $roles
    ) {}
}
