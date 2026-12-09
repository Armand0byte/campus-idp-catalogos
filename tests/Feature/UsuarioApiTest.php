<?php

namespace Tests\Feature;

use App\Events\RolesUsuarioActualizados;
use App\Events\UsuarioDadoDeBaja;
use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Bitacora;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

class UsuarioApiTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Event::fake([UsuarioDadoDeBaja::class, RolesUsuarioActualizados::class]);
        $this->admin = $this->usuario('admin@campus.edu', ['ADMIN']);
    }

    private function usuario(string $correo, array $roles = ['ESTUDIANTE'], string $estado = 'ACTIVO'): Usuario
    {
        $usuario = (new UsuarioRepository())->crear([
            'codigo' => 'U-'.strtoupper(strstr($correo, '@', true)),
            'nombres' => ucfirst(strstr($correo, '@', true)),
            'apellidos' => 'Prueba',
            'correo' => $correo,
        ], $roles);
        $usuario->update(['estado' => $estado]);

        return $usuario;
    }

    private function alta(array $cambios = []): array
    {
        return [
            'codigo' => 'EST-2026045',
            'nombres' => 'Ana Sofía',
            'apellidos' => 'Hernández',
            'correo' => 'ana.hernandez@campus.edu',
            'roles' => ['ESTUDIANTE'],
            ...$cambios,
        ];
    }

    // ---------- Acceso ----------

    public function test_sin_sesion_responde_401(): void
    {
        $this->getJson('/api/v1/usuarios')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_NO_AUTENTICADO');
    }

    public function test_usuario_sin_rol_admin_responde_403_y_cuenta_inactiva_401(): void
    {
        $this->actuarComo($this->usuario('docente@campus.edu', ['DOCENTE']))
            ->getJson('/api/v1/usuarios')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_SIN_PERMISO');

        $this->actuarComo($this->usuario('exadmin@campus.edu', ['ADMIN'], 'INACTIVO'))
            ->getJson('/api/v1/usuarios')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_CUENTA_NO_ACTIVA');
    }

    public function test_token_invalido_responde_401_y_admin_con_varios_roles_entra(): void
    {
        $this->withToken('no-es-un-jwt')
            ->getJson('/api/v1/usuarios')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');

        // El permiso se evalúa con todos sus roles, no solo con el principal.
        $this->actuarComo($this->usuario('docente.admin@campus.edu', ['DOCENTE', 'ADMIN']))
            ->getJson('/api/v1/usuarios')
            ->assertOk();
    }

    // ---------- Listado ----------

    public function test_lista_con_filtros_y_meta_de_paginacion(): void
    {
        $this->usuario('carlos@campus.edu', ['DOCENTE']);
        $this->usuario('diego@campus.edu', ['ESTUDIANTE'], 'INACTIVO');

        $this->actuarComo($this->admin)
            ->getJson('/api/v1/usuarios?rol=docente&per_page=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.correo', 'carlos@campus.edu')
            ->assertJsonPath('data.0.roles', ['DOCENTE'])
            ->assertJsonPath('meta', ['page' => 1, 'per_page' => 5, 'total' => 1, 'last_page' => 1]);

        $this->getJson('/api/v1/usuarios?estado=INACTIVO')->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/usuarios?estado=BORRADO&per_page=500')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDACION')
            ->assertJsonStructure(['detalle' => ['estado', 'per_page']]);
    }

    public function test_muestra_un_usuario_o_responde_404(): void
    {
        $this->actuarComo($this->admin)
            ->getJson("/api/v1/usuarios/{$this->admin->id}")
            ->assertOk()
            ->assertJsonPath('id', $this->admin->id)
            ->assertJsonMissingPath('password');

        $this->getJson('/api/v1/usuarios/no-existe')
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_USUARIO_NO_ENCONTRADO');
        $this->getJson('/api/v1/usuarios/'.Str::uuid())->assertStatus(404);
    }

    // ---------- CU-04 Alta individual ----------

    public function test_alta_responde_201_con_usuario_resumen_y_encola_activacion(): void
    {
        $respuesta = $this->actuarComo($this->admin)
            ->postJson('/api/v1/usuarios', $this->alta(['roles' => ['estudiante', 'DOCENTE']]))
            ->assertStatus(201)
            ->assertJsonPath('estado', 'PENDIENTE')
            ->assertJsonPath('codigo', 'EST-2026045')
            ->assertJsonPath('roles', ['DOCENTE', 'ESTUDIANTE'])
            ->assertJsonPath('origen', 'MANUAL')
            ->assertJsonMissingPath('data');

        Bus::assertDispatched(EnviarCorreoActivacionJob::class);
        $this->assertSame($this->admin->id, Bitacora::where('accion', 'USUARIO_CREADO')->sole()->actor_id);
        $this->assertTrue(Str::isUuid($respuesta->json('id')));
    }

    public function test_alta_valida_datos_y_rechaza_duplicados(): void
    {
        $this->actuarComo($this->admin);

        $this->postJson('/api/v1/usuarios', $this->alta(['correo' => 'no-es-correo', 'roles' => [], 'codigo' => '=1+1']))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDACION')
            ->assertJsonStructure(['detalle' => ['correo', 'roles', 'codigo']]);

        $this->postJson('/api/v1/usuarios', $this->alta(['roles' => ['DIRECTOR']]))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_ROL_INEXISTENTE');

        $this->postJson('/api/v1/usuarios', $this->alta())->assertStatus(201);
        $this->postJson('/api/v1/usuarios', $this->alta(['codigo' => 'EST-OTRO']))
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_CORREO_DUPLICADO');
    }

    // ---------- CU-07 Roles ----------

    public function test_actualiza_roles(): void
    {
        $usuario = $this->usuario('luis@campus.edu');

        $this->actuarComo($this->admin)
            ->patchJson("/api/v1/usuarios/{$usuario->id}/roles", ['roles' => ['DOCENTE']])
            ->assertOk()
            ->assertJsonPath('roles', ['DOCENTE']);

        $this->patchJson("/api/v1/usuarios/{$this->admin->id}/roles", ['roles' => ['DOCENTE']])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_AUTO_QUITAR_ADMIN');

        $this->patchJson("/api/v1/usuarios/{$usuario->id}/roles", ['roles' => ['DOCENTE', 'docente']])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDACION');
    }

    // ---------- CU-06 Baja ----------

    public function test_da_de_baja_con_motivo(): void
    {
        $usuario = $this->usuario('baja@campus.edu');

        $this->actuarComo($this->admin)
            ->postJson("/api/v1/usuarios/{$usuario->id}/baja", ['motivo' => 'Egresado'])
            ->assertOk()
            ->assertJsonPath('estado', 'INACTIVO')
            ->assertJsonPath('motivo_baja', 'Egresado');

        Event::assertDispatched(UsuarioDadoDeBaja::class);

        $this->postJson("/api/v1/usuarios/{$usuario->id}/baja")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_USUARIO_INACTIVO');

        $this->postJson("/api/v1/usuarios/{$this->admin->id}/baja")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_AUTO_BAJA');
    }
}
