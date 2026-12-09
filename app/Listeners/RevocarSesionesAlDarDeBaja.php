<?php

namespace App\Listeners;

use App\Events\UsuarioDadoDeBaja;
use App\Services\TokenService;

/**
 * CU-06: UsuarioService::darDeBaja() despacha UsuarioDadoDeBaja ya confirmada la baja. El middleware 'jwt'
 * ya rechaza a una cuenta INACTIVA; esto además revoca sus refresh tokens. Laravel descubre el listener solo.
 */
class RevocarSesionesAlDarDeBaja
{
    public function __construct(private readonly TokenService $tokens) {}

    public function handle(UsuarioDadoDeBaja $event): void
    {
        $this->tokens->revocarTodosDeUsuario($event->usuarioId);
    }
}
