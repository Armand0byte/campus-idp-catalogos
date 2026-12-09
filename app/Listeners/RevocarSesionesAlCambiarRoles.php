<?php

namespace App\Listeners;

use App\Events\RolesUsuarioActualizados;
use App\Services\TokenService;

/**
 * CU-07: los access tokens llevan los roles en sus claims. Al cambiarlos se revocan las sesiones, para que
 * el usuario vuelva a entrar con un token que tenga los roles nuevos. Laravel descubre el listener solo.
 */
class RevocarSesionesAlCambiarRoles
{
    public function __construct(private readonly TokenService $tokens) {}

    public function handle(RolesUsuarioActualizados $event): void
    {
        $this->tokens->revocarTodosDeUsuario($event->usuarioId);
    }
}
