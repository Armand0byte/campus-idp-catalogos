<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Services\TokenService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * Integración entre autenticación (A, CU-01) y gestión de usuarios (B): roles N:M en el login y el JWT,
 * y revocación de sesiones al dar de baja (CU-06) o cambiar roles (CU-07). Sin Event::fake: corren los listeners.
 */
class SesionesGestionUsuariosTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private const CLAVE = 'Clave-Valida-123!';

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->configurarJwt();
        $this->admin = $this->usuario('admin@campus.edu', ['ADMIN']);
    }

    private function usuario(string $correo, array $roles): Usuario
    {
        $usuario = (new UsuarioRepository())->crear([
            'codigo' => 'U-'.strtoupper(strstr($correo, '@', true)),
            'nombres' => 'Nombre',
            'apellidos' => 'Apellido',
            'correo' => $correo,
        ], $roles);
        $usuario->update(['estado' => 'ACTIVO', 'password' => Hash::make(self::CLAVE)]);

        return $usuario;
    }

    private function abrirSesion(Usuario $usuario): void
    {
        app(TokenService::class)->crearRefresh($usuario, Request::create('/'));
    }

    public function test_el_login_entrega_el_rol_principal_y_todos_los_roles(): void
    {
        $this->usuario('docente@campus.edu', ['ESTUDIANTE', 'DOCENTE']);

        $respuesta = $this->postJson('/api/v1/auth/login', ['correo' => 'docente@campus.edu', 'password' => self::CLAVE])
            ->assertOk()
            ->assertJsonPath('usuario.rol', 'DOCENTE')
            ->assertJsonPath('usuario.roles', ['DOCENTE', 'ESTUDIANTE']);

        $claims = JWT::decode($respuesta->json('access_token'), new Key(file_get_contents(config('oidc.public_key_path')), 'RS256'));
        $this->assertSame('DOCENTE', $claims->rol);
        $this->assertSame(['DOCENTE', 'ESTUDIANTE'], $claims->roles);
    }

    public function test_dar_de_baja_revoca_todas_las_sesiones_del_usuario(): void
    {
        $ana = $this->usuario('ana@campus.edu', ['ESTUDIANTE']);
        $this->abrirSesion($ana);
        [$jwtAna] = app(TokenService::class)->emitirAccessToken($ana);

        $this->actuarComo($this->admin)->postJson("/api/v1/usuarios/{$ana->id}/baja")->assertOk();

        $this->assertSame(0, RefreshToken::where('usuario_id', $ana->id)->whereNull('revocado_en')->count());
        $this->assertNotNull(Cache::get('jwt:valido_desde:'.$ana->id));
        $this->withToken($jwtAna)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_quitar_el_rol_admin_corta_el_acceso_y_revoca_sus_sesiones(): void
    {
        $otro = $this->usuario('otro.admin@campus.edu', ['ADMIN']);
        $this->abrirSesion($otro);
        [$jwtOtro] = app(TokenService::class)->emitirAccessToken($otro);

        $this->actuarComo($this->admin)
            ->patchJson("/api/v1/usuarios/{$otro->id}/roles", ['roles' => ['DOCENTE']])
            ->assertOk();

        $this->assertSame(0, RefreshToken::where('usuario_id', $otro->id)->whereNull('revocado_en')->count());

        // Su token anterior ya no administra usuarios: 401 si la revocación lo alcanza (emitido en un segundo
        // anterior) o 403 porque los roles se leen de la base de datos en cada petición.
        $estado = $this->withToken($jwtOtro)->getJson('/api/v1/usuarios')->status();
        $this->assertContains($estado, [401, 403]);
    }

    public function test_un_cambio_de_roles_sin_diferencias_no_revoca_sesiones(): void
    {
        $docente = $this->usuario('docente@campus.edu', ['DOCENTE']);
        $this->abrirSesion($docente);

        $this->actuarComo($this->admin)
            ->patchJson("/api/v1/usuarios/{$docente->id}/roles", ['roles' => ['docente']])
            ->assertOk();

        $this->assertSame(1, RefreshToken::where('usuario_id', $docente->id)->whereNull('revocado_en')->count());
    }
}
