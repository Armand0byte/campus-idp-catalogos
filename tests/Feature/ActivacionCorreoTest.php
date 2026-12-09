<?php

namespace Tests\Feature;

use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Bitacora;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Services\NotificacionCuentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use RuntimeException;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * CU-04: si el servidor de correo falla (p. ej. Gmail rechaza la contraseña con QUEUE_CONNECTION=sync),
 * la cuenta queda creada, la API responde con un aviso en vez de 500 y la activación se puede reenviar.
 */
class ActivacionCorreoTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->admin = (new UsuarioRepository())->crear([
            'codigo' => 'ADM-1', 'nombres' => 'Laura', 'apellidos' => 'Mendoza', 'correo' => 'admin@campus.edu',
        ], ['ADMIN']);
        $this->admin->update(['estado' => 'ACTIVO']);
        $this->actuarComo($this->admin);
    }

    private function correoCaido(): void
    {
        $this->app->instance(NotificacionCuentaService::class, new class extends NotificacionCuentaService
        {
            public function programarActivacion(string $usuarioId, string $correo, string $nombres): void
            {
                throw new RuntimeException('535-5.7.8 Username and Password not accepted.');
            }
        });
    }

    private function alta(string $correo = 'ana@campus.edu'): array
    {
        return ['codigo' => 'EST-'.strtoupper(strstr($correo, '@', true)), 'nombres' => 'Ana', 'apellidos' => 'Pérez',
            'correo' => $correo, 'roles' => ['ESTUDIANTE']];
    }

    public function test_si_el_correo_falla_el_alta_responde_201_con_aviso_y_no_500(): void
    {
        $this->correoCaido();

        $this->postJson('/api/v1/usuarios', $this->alta())
            ->assertStatus(201)
            ->assertJsonPath('estado', 'PENDIENTE')
            ->assertJsonPath('correo', 'ana@campus.edu')
            ->assertJsonPath('aviso', fn (string $aviso) => str_contains($aviso, 'Reenviar activación'));

        $usuario = Usuario::where('correo', 'ana@campus.edu')->sole();
        $this->assertSame(1, Bitacora::where('accion', 'USUARIO_CREADO')->where('entidad_id', $usuario->id)->count());
        $this->assertSame(1, Bitacora::where('accion', 'ACTIVACION_NO_ENVIADA')->where('entidad_id', $usuario->id)->count());
    }

    public function test_reenvia_la_activacion_a_una_cuenta_pendiente(): void
    {
        $usuario = (new UsuarioRepository())->crear($this->alta(), ['ESTUDIANTE']);

        $this->postJson("/api/v1/usuarios/{$usuario->id}/activacion")
            ->assertOk()
            ->assertJsonPath('id', $usuario->id)
            ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'nuevo enlace'));

        Bus::assertDispatched(EnviarCorreoActivacionJob::class, fn ($job) => $job->usuarioId === $usuario->id);
        $this->assertSame($this->admin->id, Bitacora::where('accion', 'ACTIVACION_REENVIADA')->sole()->actor_id);
    }

    public function test_no_reenvia_a_cuentas_que_no_estan_pendientes_ni_a_ids_inexistentes(): void
    {
        $this->postJson("/api/v1/usuarios/{$this->admin->id}/activacion")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_USUARIO_NO_PENDIENTE');

        $this->postJson('/api/v1/usuarios/no-existe/activacion')
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_USUARIO_NO_ENCONTRADO');

        Bus::assertNotDispatched(EnviarCorreoActivacionJob::class);
    }

    public function test_si_el_reenvio_falla_responde_503_y_la_cuenta_sigue_pendiente(): void
    {
        $usuario = (new UsuarioRepository())->crear($this->alta(), ['ESTUDIANTE']);
        $this->correoCaido();

        $this->postJson("/api/v1/usuarios/{$usuario->id}/activacion")
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'ERR_CORREO_NO_ENVIADO');

        $this->assertSame('PENDIENTE', $usuario->refresh()->estado);
        $this->assertSame(0, Bitacora::where('accion', 'ACTIVACION_REENVIADA')->count());
    }

    public function test_en_la_carga_csv_el_correo_caido_se_informa_como_aviso(): void
    {
        $this->correoCaido();
        $csv = "codigo,nombres,apellidos,correo,roles\nEST-1,Ana,Pérez,ana@campus.edu,ESTUDIANTE\n";

        $this->post('/api/v1/usuarios/importaciones', [
            'archivo' => UploadedFile::fake()->createWithContent('usuarios.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('creados', 1)
            ->assertJsonPath('fallidos', 0)
            ->assertJsonPath('correos_encolados', 0)
            ->assertJsonPath('avisos.0.fila', 2);
    }

    public function test_registro_recibe_201_aunque_el_correo_falle(): void
    {
        config(['usuarios.integraciones.registro.llaves_sha256' => [hash('sha256', 'llave-registro')]]);
        $this->correoCaido();

        $this->withoutToken()->withHeader('X-API-Key', 'llave-registro')
            ->postJson('/api/v1/integraciones/registro/estudiantes', [
                'codigo' => 'HM21001', 'nombres' => 'Luis', 'apellidos' => 'Gómez', 'correo' => 'hm21001@campus.edu',
            ])
            ->assertStatus(201)
            ->assertJsonPath('estado', 'PENDIENTE');
    }
}
