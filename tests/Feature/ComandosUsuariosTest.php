<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComandosUsuariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_admin_sin_argumento_usa_el_correo_configurado_y_reactiva_la_cuenta(): void
    {
        config(['usuarios.auth_provisional.correo' => 'admin.dev@campus.edu']);

        $this->artisan('dev:admin')->assertSuccessful();

        $admin = Usuario::where('correo', 'admin.dev@campus.edu')->sole();
        $this->assertSame('ACTIVO', $admin->estado);
        $this->assertSame(['ADMIN'], $admin->codigosRoles());

        // Si quedó dada de baja durante las pruebas, el comando la reactiva sin duplicarla.
        $admin->update(['estado' => 'INACTIVO', 'motivo_baja' => 'Prueba']);
        $this->artisan('dev:admin', ['correo' => 'ADMIN.DEV@campus.edu'])->assertSuccessful();

        $this->assertSame(1, Usuario::count());
        $this->assertSame('ACTIVO', $admin->refresh()->estado);
        $this->assertNull($admin->motivo_baja);
    }

    public function test_dev_admin_rechaza_un_correo_invalido(): void
    {
        $this->artisan('dev:admin', ['correo' => 'no-es-correo'])->assertFailed();

        $this->assertSame(0, Usuario::count());
    }

    public function test_genera_una_llave_de_registro_y_su_hash(): void
    {
        $this->artisan('usuarios:llave-registro')
            ->expectsOutputToContain('X-API-Key: ')
            ->expectsOutputToContain('Hash para INTEGRACION_REGISTRO_LLAVES_SHA256: ')
            ->assertSuccessful();
    }
}
