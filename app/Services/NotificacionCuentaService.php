<?php

namespace App\Services;

use App\Jobs\EnviarCorreoActivacionJob;
use App\Jobs\EnviarCorreoRecuperacionJob;

class NotificacionCuentaService
{
    /**
     * Punto de entrada para el módulo de usuarios: se llama al crear un usuario PENDIENTE
     * (alta individual o fila de un CSV). El token se emite y el correo se envía en el job,
     * por lo que el token en claro nunca viaja en la cola.
     *
     * `afterCommit()` evita que el job corra antes de que se confirme la transacción que
     * creó al usuario (el job lee esa fila).
     */
    public function programarActivacion(string $usuarioId, string $correo, string $nombres): void
    {
        EnviarCorreoActivacionJob::dispatch($usuarioId, $correo, $nombres)
            ->onQueue('correos-activacion')
            ->afterCommit();
    }

    public function programarRecuperacion(string $usuarioId, string $correo, string $nombres): void
    {
        EnviarCorreoRecuperacionJob::dispatch($usuarioId, $correo, $nombres)
            ->onQueue('correos-prioritarios')
            ->afterCommit();
    }
}
