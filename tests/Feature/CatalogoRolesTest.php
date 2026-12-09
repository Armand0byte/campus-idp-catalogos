<?php

namespace Tests\Feature;

use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Rol;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Services\TokenService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * Catálogo de roles acordado con los grupos (migración 2026_12_09_000001): roles institucionales,
 * roles de cada aplicación con prefijo de grupo y el rol principal por `prioridad`.
 */
class CatalogoRolesTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private function usuario(string $correo, array $roles): Usuario
    {
        $usuario = (new UsuarioRepository())->crear([
            'codigo' => 'U-'.strtoupper(Str::random(8)),
            'nombres' => 'Prueba',
            'apellidos' => 'Roles',
            'correo' => $correo,
        ], $roles);
        $usuario->update(['estado' => 'ACTIVO']);

        return $usuario;
    }

    public function test_el_catalogo_tiene_los_roles_acordados_y_no_tiene_soporte(): void
    {
        $this->assertNull(Rol::find('SOPORTE'));

        $this->assertSame(
            ['ADMIN', 'VICEDECANO', 'DIRECTOR_ESCUELA', 'JEFE_DEPARTAMENTO', 'DOCENTE', 'EMPLEADO', 'EGRESADO', 'ESTUDIANTE'],
            Rol::where('ambito', Rol::AMBITO_INSTITUCIONAL)->orderBy('prioridad')->pluck('codigo')->all(),
        );

        foreach ([
            'G02_ADMIN' => 'G02', 'G02_ENCARGADO' => 'G02',
            'G04_BIBLIOTECARIO' => 'G04', 'G04_DIRECTOR_BIBLIOTECA' => 'G04',
            'G05_COLECTOR' => 'G05', 'G05_COLECTOR_GENERAL' => 'G05',
            'G06_ADMIN' => 'G06', 'G06_COORDINADOR_TG' => 'G06',
            'G07_ADMIN_MENSAJERIA' => 'G07', 'G08_ADMIN_SISTEMA' => 'G08',
        ] as $codigo => $ambito) {
            $this->assertSame($ambito, Rol::findOrFail($codigo)->ambito, $codigo);
        }
    }

    public function test_get_roles_lista_primero_los_institucionales_y_solo_para_admin(): void
    {
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);

        $data = $this->actuarComo($admin)->getJson('/api/v1/usuarios/roles')
            ->assertOk()
            ->assertJsonStructure(['data' => [['codigo', 'nombre', 'ambito', 'descripcion']]])
            ->json('data');

        $this->assertSame('ADMIN', $data[0]['codigo']);
        $ambitos = array_column($data, 'ambito');
        $this->assertSame(['INSTITUCIONAL', 'G02', 'G04', 'G05', 'G06', 'G07', 'G08'], array_values(array_unique($ambitos)));
        $this->assertNotContains('SOPORTE', array_column($data, 'codigo'));

        $this->actuarComo($this->usuario('docente@campus.edu', ['DOCENTE']))
            ->getJson('/api/v1/usuarios/roles')
            ->assertStatus(403);
    }

    public function test_el_rol_principal_sigue_la_prioridad_del_catalogo(): void
    {
        $casos = [
            'vice@campus.edu' => [['ESTUDIANTE', 'DOCENTE', 'VICEDECANO'], 'VICEDECANO'],
            'biblio@campus.edu' => [['G04_BIBLIOTECARIO', 'DOCENTE'], 'DOCENTE'],
            'egresado@campus.edu' => [['ESTUDIANTE', 'EGRESADO'], 'EGRESADO'],
            'mensajes@campus.edu' => [['G07_ADMIN_MENSAJERIA'], 'G07_ADMIN_MENSAJERIA'],
            'admin@campus.edu' => [['G06_ADMIN', 'ADMIN', 'ESTUDIANTE'], 'ADMIN'],
        ];

        foreach ($casos as $correo => [$roles, $principal]) {
            $this->assertSame($principal, $this->usuario($correo, $roles)->load('roles')->rolPrincipal(), $correo);
        }
    }

    public function test_el_jwt_lleva_los_roles_nuevos_y_el_principal(): void
    {
        $this->configurarJwt();
        $usuario = $this->usuario('director@campus.edu', ['DOCENTE', 'DIRECTOR_ESCUELA', 'G06_COORDINADOR_TG']);

        [$jwt] = app(TokenService::class)->emitirAccessToken($usuario->load('roles'));
        $claims = JWT::decode($jwt, new Key(file_get_contents(config('oidc.public_key_path')), 'RS256'));

        $this->assertSame('DIRECTOR_ESCUELA', $claims->rol);
        $this->assertSame(['DIRECTOR_ESCUELA', 'DOCENTE', 'G06_COORDINADOR_TG'], $claims->roles);
    }

    public function test_el_admin_de_una_aplicacion_no_administra_el_idp(): void
    {
        foreach (['G02_ADMIN', 'G06_ADMIN', 'G05_COLECTOR_GENERAL', 'G07_ADMIN_MENSAJERIA', 'G08_ADMIN_SISTEMA'] as $rol) {
            $this->actuarComo($this->usuario(strtolower($rol).'@campus.edu', [$rol]))
                ->getJson('/api/v1/usuarios')
                ->assertStatus(403)
                ->assertJsonPath('error_code', 'ERR_SIN_PERMISO');
        }
    }

    public function test_se_pueden_asignar_roles_nuevos_y_soporte_ya_no_existe(): void
    {
        Bus::fake();
        $admin = $this->usuario('admin@campus.edu', ['ADMIN']);

        $this->actuarComo($admin)->postJson('/api/v1/usuarios', [
            'codigo' => 'BIB-001', 'nombres' => 'Marta', 'apellidos' => 'Ruiz',
            'correo' => 'marta.ruiz@campus.edu', 'roles' => ['empleado', 'G04_BIBLIOTECARIO'],
        ])->assertCreated()->assertJsonPath('roles', ['EMPLEADO', 'G04_BIBLIOTECARIO']);
        Bus::assertDispatched(EnviarCorreoActivacionJob::class);

        $this->actuarComo($admin)->postJson('/api/v1/usuarios', [
            'codigo' => 'SOP-001', 'nombres' => 'Luis', 'apellidos' => 'Soto',
            'correo' => 'luis.soto@campus.edu', 'roles' => ['SOPORTE'],
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_ROL_INEXISTENTE');
    }

    public function test_la_migracion_pasa_soporte_a_empleado(): void
    {
        $migracion = require database_path('migrations/2026_12_09_000001_actualizar_catalogo_roles.php');
        $migracion->down();

        $soporte = $this->usuario('soporte@campus.edu', ['SOPORTE']);
        $ambos = $this->usuario('ambos@campus.edu', ['SOPORTE', 'DOCENTE']);

        $migracion->up();

        $this->assertNull(Rol::find('SOPORTE'));
        $this->assertSame(['EMPLEADO'], $soporte->fresh()->codigosRoles());
        $this->assertSame(['DOCENTE', 'EMPLEADO'], $ambos->fresh()->codigosRoles());
        $this->assertSame(0, DB::table('usuario_rol')->where('rol_codigo', 'SOPORTE')->count());
    }
}
