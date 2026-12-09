<?php

namespace Tests\Feature;

use Tests\TestCase;

class ComandosUsuariosTest extends TestCase
{
    public function test_genera_una_llave_de_registro_y_su_hash(): void
    {
        $this->artisan('usuarios:llave-registro')
            ->expectsOutputToContain('X-API-Key: ')
            ->expectsOutputToContain('Hash para INTEGRACION_REGISTRO_LLAVES_SHA256: ')
            ->assertSuccessful();
    }
}
