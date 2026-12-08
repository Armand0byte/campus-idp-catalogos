<?php

namespace Tests\Feature;

use App\Events\RolesUsuarioActualizados;
use App\Events\UsuarioDadoDeBaja;
use App\Exceptions\GestionUsuarioException;
use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Bitacora;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Services\UsuarioService;
use App\Support\ActorBitacora;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class UsuarioServiceTest extends TestCase
{
    use RefreshDatabase;

    private UsuarioService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Event::fake([UsuarioDadoDeBaja::class, RolesUsuarioActualizados::class]);
        $this->service = app(UsuarioService::class);
    }

    private function usuario(string $correo, array $roles = ['ESTUDIANTE'], string $estado = 'ACTIVO'): Usuario
    {
        $usuario = (new UsuarioRepository())->crear([
            'codigo' => 'U-'.strtoupper(strstr($correo, '@', true)),
            'nombres' => 'Nombre',
            'apellidos' => 'Apellido',
            'correo' => $correo,
        ], $roles);
        $usuario->update(['estado' => $estado]);

        return $usuario;
    }

    private function datosAlta(array $cambios = []): array
    {
        return [
            'codigo' => 'EST-2026001',
            'nombres' => 'Ana Sofía',
            'apellidos' => 'Hernández',
            'correo' => 'ana.hernandez@campus.edu',
            ...$cambios,
        ];
    }

    private function esperarError(string $codigo, callable $accion): void
    {
        try {
            $accion();
            $this->fail("Se esperaba {$codigo}.");
        } catch (GestionUsuarioException $e) {
            $this->assertSame($codigo, $e->errorCode);
        }
    }

    // ---------- CU-04 Alta ----------

    public function test_alta_crea_pendiente_programa_activacion_y_registra_bitacora(): void
    {
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);

        $usuario = $this->service->darDeAlta($this->datosAlta(), ['ESTUDIANTE'], ActorBitacora::usuario($admin->id));

        $this->assertSame('PENDIENTE', $usuario->estado);
        $this->assertSame('MANUAL', $usuario->origen);
        $this->assertSame(['ESTUDIANTE'], $usuario->codigosRoles());
        Bus::assertDispatched(EnviarCorreoActivacionJob::class, fn ($job) => $job->usuarioId === $usuario->id);

        $registro = Bitacora::where('accion', 'USUARIO_CREADO')->sole();
        $this->assertSame($admin->id, $registro->actor_id);
        $this->assertSame($usuario->id, $registro->entidad_id);
        $this->assertSame('ana.hernandez@campus.edu', $registro->datos['correo']);
    }

    public function test_alta_rechaza_correo_y_codigo_duplicados(): void
    {
        $this->service->darDeAlta($this->datosAlta(), ['ESTUDIANTE'], ActorBitacora::sistema());

        $this->esperarError('ERR_CORREO_DUPLICADO', fn () => $this->service->darDeAlta(
            $this->datosAlta(['codigo' => 'EST-OTRO', 'correo' => 'ANA.Hernandez@campus.edu']),
            ['ESTUDIANTE'],
            ActorBitacora::sistema()
        ));

        $this->esperarError('ERR_CODIGO_DUPLICADO', fn () => $this->service->darDeAlta(
            $this->datosAlta(['codigo' => 'est-2026001', 'correo' => 'otra@campus.edu']),
            ['ESTUDIANTE'],
            ActorBitacora::sistema()
        ));

        $this->assertSame(1, Usuario::count());
        $this->assertSame(1, Bitacora::count());
    }

    public function test_alta_rechaza_roles_vacios_o_inexistentes(): void
    {
        $this->esperarError('ERR_VALIDACION', fn () => $this->service->darDeAlta($this->datosAlta(), [], ActorBitacora::sistema()));
        $this->esperarError('ERR_ROL_INEXISTENTE', fn () => $this->service->darDeAlta($this->datosAlta(), ['DIRECTOR'], ActorBitacora::sistema()));

        $this->assertSame(0, Usuario::count());
        Bus::assertNotDispatched(EnviarCorreoActivacionJob::class);
    }

    public function test_alta_desde_registro_guarda_el_origen_y_la_integracion(): void
    {
        $usuario = $this->service->darDeAlta($this->datosAlta(), ['ESTUDIANTE'], ActorBitacora::integracion('REGISTRO'), 'REGISTRO');

        $this->assertSame('REGISTRO', $usuario->origen);
        $this->assertNull($usuario->roles->first()->pivot->asignado_por);
        $this->assertSame('REGISTRO', Bitacora::sole()->actor_id);
    }

    // ---------- CU-06 Baja ----------

    public function test_baja_inactiva_anula_enlaces_y_emite_evento(): void
    {
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);
        $pendiente = $this->usuario('pendiente@campus.edu', estado: 'PENDIENTE');
        TokenCuenta::create([
            'usuario_id' => $pendiente->id,
            'tipo' => 'ACTIVACION',
            'token_hash' => hash('sha256', 'token-de-prueba'),
            'expira_en' => now()->addDay(),
        ]);

        $this->service->darDeBaja($pendiente->id, 'Retiro voluntario', ActorBitacora::usuario($admin->id));
        $pendiente->refresh();

        $this->assertSame('INACTIVO', $pendiente->estado);
        $this->assertSame('Retiro voluntario', $pendiente->motivo_baja);
        $this->assertSame($admin->id, $pendiente->dado_baja_por);
        $this->assertSame(0, TokenCuenta::whereNull('usado_en')->count());
        Event::assertDispatched(UsuarioDadoDeBaja::class, fn ($e) => $e->usuarioId === $pendiente->id);
        $this->assertSame('PENDIENTE', Bitacora::where('accion', 'USUARIO_BAJA')->sole()->datos['estado_anterior']);
    }

    public function test_cuenta_dada_de_baja_no_se_activa_con_un_enlace_emitido_despues(): void
    {
        $pendiente = $this->usuario('pendiente@campus.edu', estado: 'PENDIENTE');
        $this->service->darDeBaja($pendiente->id, null, ActorBitacora::sistema());

        // Simula el job de activación que alcanzó a emitir su token justo después de la baja.
        TokenCuenta::create([
            'usuario_id' => $pendiente->id,
            'tipo' => 'ACTIVACION',
            'token_hash' => hash('sha256', $token = str_repeat('a', 64)),
            'expira_en' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/cuenta/validar-token?tipo=ACTIVACION&token='.$token)
            ->assertStatus(409)->assertJsonPath('error_code', 'ERR_CUENTA_NO_PENDIENTE');

        $this->postJson('/api/v1/cuenta/activar', [
            'token' => $token,
            'password_nueva' => 'CampusSegura#2026',
            'password_confirmacion' => 'CampusSegura#2026',
        ])->assertStatus(409)->assertJsonPath('error_code', 'ERR_CUENTA_NO_PENDIENTE');

        $this->assertSame('INACTIVO', $pendiente->refresh()->estado);
    }

    public function test_baja_rechaza_inexistente_auto_baja_y_usuario_ya_inactivo(): void
    {
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);
        $this->usuario('admin2@campus.edu', ['ADMIN']);
        $inactivo = $this->usuario('inactivo@campus.edu', estado: 'INACTIVO');
        $actor = ActorBitacora::usuario($admin->id);

        $this->esperarError('ERR_USUARIO_NO_ENCONTRADO', fn () => $this->service->darDeBaja('no-es-uuid', null, $actor));
        $this->esperarError('ERR_AUTO_BAJA', fn () => $this->service->darDeBaja($admin->id, null, $actor));
        $this->esperarError('ERR_USUARIO_INACTIVO', fn () => $this->service->darDeBaja($inactivo->id, null, $actor));

        Event::assertNotDispatched(UsuarioDadoDeBaja::class);
    }

    public function test_baja_no_deja_el_sistema_sin_administrador_activo(): void
    {
        $unicoAdmin = $this->usuario('admin@campus.edu', ['ADMIN']);

        $this->esperarError('ERR_ULTIMO_ADMIN', fn () => $this->service->darDeBaja($unicoAdmin->id, null, ActorBitacora::sistema()));

        $this->usuario('admin2@campus.edu', ['ADMIN']);
        $this->service->darDeBaja($unicoAdmin->id, null, ActorBitacora::sistema());
        $this->assertSame('INACTIVO', $unicoAdmin->refresh()->estado);
    }

    // ---------- CU-07 Roles ----------

    public function test_actualiza_roles_registra_cambios_y_emite_evento(): void
    {
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);
        $docente = $this->usuario('docente@campus.edu', ['ESTUDIANTE']);

        $usuario = $this->service->actualizarRoles($docente->id, ['docente', 'ESTUDIANTE'], ActorBitacora::usuario($admin->id));

        $this->assertSame(['DOCENTE', 'ESTUDIANTE'], $usuario->codigosRoles());
        Event::assertDispatched(RolesUsuarioActualizados::class, fn ($e) => $e->roles === ['DOCENTE', 'ESTUDIANTE']);

        $datos = Bitacora::where('accion', 'ROLES_ACTUALIZADOS')->sole()->datos;
        $this->assertSame(['ESTUDIANTE'], $datos['antes']);
        $this->assertSame(['DOCENTE'], $datos['agregados']);
        $this->assertSame([], $datos['quitados']);
    }

    public function test_actualizar_roles_sin_cambios_no_registra_ni_emite(): void
    {
        $docente = $this->usuario('docente@campus.edu', ['DOCENTE']);

        $this->service->actualizarRoles($docente->id, ['DOCENTE'], ActorBitacora::sistema());

        $this->assertSame(0, Bitacora::count());
        Event::assertNotDispatched(RolesUsuarioActualizados::class);
    }

    public function test_protege_el_rol_de_administrador(): void
    {
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);

        $this->esperarError('ERR_AUTO_QUITAR_ADMIN', fn () => $this->service->actualizarRoles($admin->id, ['DOCENTE'], ActorBitacora::usuario($admin->id)));
        $this->esperarError('ERR_ULTIMO_ADMIN', fn () => $this->service->actualizarRoles($admin->id, ['DOCENTE'], ActorBitacora::sistema()));
        $this->esperarError('ERR_ROL_INEXISTENTE', fn () => $this->service->actualizarRoles($admin->id, ['ADMIN', 'DIRECTOR'], ActorBitacora::sistema()));

        $this->assertSame(['ADMIN'], $admin->refresh()->codigosRoles());
    }
}
