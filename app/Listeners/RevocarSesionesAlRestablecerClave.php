<?php

namespace App\Listeners;

use App\Events\ContrasenaRestablecida;
use App\Services\TokenService;

/**
 * CuentaCicloVidaService::restablecerClave() ya despacha ContrasenaRestablecida::dispatch($usuario->id)
 * y deja a Auth la revocación. Laravel 11 descubre este listener automáticamente.
 */
class RevocarSesionesAlRestablecerClave
{
    public function __construct(private readonly TokenService $tokens) {}

    public function handle(ContrasenaRestablecida $event): void
    {
        // Tolerante al nombre de la propiedad pública del evento (usuarioId, usuario_id, id...).
        $props = get_object_vars($event);
        $id = $event->usuarioId ?? $event->usuario_id ?? $event->id ?? (string) reset($props);

        $this->tokens->revocarTodosDeUsuario((string) $id);
    }
}
