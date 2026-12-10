<?php

namespace Tests\Feature;

use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Bitacora;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CrearAdministradorTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-Segura-2026!';

    private function opciones(array $cambios = []): array
    {
        return [
            '--correo' => 'Jose.Admin@UES.edu.sv',
            '--codigo' => 'jj23001',
            '--nombres' => 'José',
            '--apellidos' => 'Jiménez',
            ...$cambios,
        ];
    }

    public function test_crea_el_primer_administrador_activo_con_su_contrasena(): void
    {
        $this->artisan('usuarios:crear-admin', $this->opciones())
            ->expectsQuestion('Contraseña (12+ caracteres, mayúscula, minúscula, número y símbolo)', self::CLAVE)
            ->expectsQuestion('Repite la contraseña', self::CLAVE)
            ->expectsOutputToContain('creado y ACTIVO')
            ->assertSuccessful();

        $admin = Usuario::where('correo', 'jose.admin@ues.edu.sv')->firstOrFail();
        $this->assertSame('ACTIVO', $admin->estado);
        $this->assertSame('JJ23001', $admin->codigo);
        $this->assertSame(['ADMIN'], $admin->codigosRoles());
        $this->assertNotNull($admin->activado_en);
        $this->assertTrue(Hash::check(self::CLAVE, $admin->password));

        $registro = Bitacora::where('accion', 'USUARIO_CREADO')->sole();
        $this->assertSame('SISTEMA', $registro->actor_tipo);
        $this->assertSame($admin->id, $registro->entidad_id);
    }

    public function test_pide_los_datos_que_faltan(): void
    {
        $this->artisan('usuarios:crear-admin')
            ->expectsQuestion('Correo', 'admin@ues.edu.sv')
            ->expectsQuestion('Código o carnet', 'ADM-001')
            ->expectsQuestion('Nombres', 'Ana')
            ->expectsQuestion('Apellidos', 'López')
            ->expectsQuestion('Contraseña (12+ caracteres, mayúscula, minúscula, número y símbolo)', self::CLAVE)
            ->expectsQuestion('Repite la contraseña', self::CLAVE)
            ->assertSuccessful();

        $this->assertTrue(Usuario::where('correo', 'admin@ues.edu.sv')->exists());
    }

    public function test_rechaza_una_contrasena_debil_o_que_no_coincide(): void
    {
        $this->artisan('usuarios:crear-admin', $this->opciones())
            ->expectsQuestion('Contraseña (12+ caracteres, mayúscula, minúscula, número y símbolo)', 'corta')
            ->expectsQuestion('Repite la contraseña', 'corta')
            ->assertFailed();

        $this->artisan('usuarios:crear-admin', $this->opciones())
            ->expectsQuestion('Contraseña (12+ caracteres, mayúscula, minúscula, número y símbolo)', self::CLAVE)
            ->expectsQuestion('Repite la contraseña', self::CLAVE.'x')
            ->assertFailed();

        $this->assertSame(0, Usuario::count());
    }

    public function test_rechaza_datos_invalidos_y_duplicados(): void
    {
        $this->artisan('usuarios:crear-admin', $this->opciones(['--correo' => 'no-es-correo']))->assertFailed();

        (new UsuarioRepository())->crear(
            ['codigo' => 'EST-1', 'nombres' => 'A', 'apellidos' => 'B', 'correo' => 'jose.admin@ues.edu.sv'],
            ['ESTUDIANTE'],
        );
        $this->artisan('usuarios:crear-admin', $this->opciones())
            ->expectsOutputToContain('Ya existe una cuenta')
            ->assertFailed();
    }

    public function test_no_crea_otro_si_ya_hay_un_administrador_activo_salvo_con_forzar(): void
    {
        (new UsuarioRepository())->crear(
            ['codigo' => 'ADM-0', 'nombres' => 'A', 'apellidos' => 'B', 'correo' => 'admin0@ues.edu.sv'],
            ['ADMIN'],
        )->update(['estado' => 'ACTIVO']);

        $this->artisan('usuarios:crear-admin', $this->opciones())
            ->expectsOutputToContain('Ya existe un administrador activo')
            ->assertFailed();

        $this->artisan('usuarios:crear-admin', $this->opciones(['--forzar' => true]))
            ->expectsQuestion('Contraseña (12+ caracteres, mayúscula, minúscula, número y símbolo)', self::CLAVE)
            ->expectsQuestion('Repite la contraseña', self::CLAVE)
            ->assertSuccessful();
    }

    public function test_con_activacion_lo_crea_pendiente_y_envia_el_correo(): void
    {
        Bus::fake();

        $this->artisan('usuarios:crear-admin', $this->opciones(['--activacion' => true]))
            ->expectsOutputToContain('PENDIENTE')
            ->assertSuccessful();

        $admin = Usuario::where('correo', 'jose.admin@ues.edu.sv')->firstOrFail();
        $this->assertSame('PENDIENTE', $admin->estado);
        $this->assertSame(['ADMIN'], $admin->codigosRoles());
        Bus::assertDispatched(EnviarCorreoActivacionJob::class);
    }
}
