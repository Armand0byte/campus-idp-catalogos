<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-Valida-123!';

    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir() . '/oidc-test-' . uniqid();
        mkdir($dir);
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($k, $priv);
        file_put_contents("$dir/private.pem", $priv);
        file_put_contents("$dir/public.pem", openssl_pkey_get_details($k)['key']);
        config([
            'oidc.private_key_path' => "$dir/private.pem", 'oidc.public_key_path' => "$dir/public.pem",
            'oidc.issuer' => 'http://localhost', 'oidc.audience' => 'campus-api',
        ]);
    }

    private function usuario(string $estado = 'ACTIVO', string $rol = 'ADMIN'): Usuario
    {
        $u = Usuario::create(['codigo' => 'T-001', 'correo' => 'a@campus.test', 'nombres' => 'A',
            'apellidos' => 'B', 'password' => Hash::make(self::CLAVE), 'estado' => $estado]);
        $u->roles()->attach($rol);

        return $u;
    }

    private function entrar()
    {
        return $this->postJson('/api/v1/auth/login', ['correo' => 'a@campus.test', 'password' => self::CLAVE]);
    }

    public function test_login_ok_con_cookie_httponly_y_contrato(): void
    {
        $this->usuario();
        $r = $this->entrar()->assertOk()
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'usuario' => ['id', 'correo', 'rol', 'roles']]);
        $this->assertSame('ADMIN', $r->json('usuario.rol'));
        $c = $r->getCookie('refresh_token', false);
        $this->assertTrue($c->isHttpOnly());
    }

    public function test_login_incorrecto_y_cuenta_pendiente(): void
    {
        $this->usuario();
        $this->postJson('/api/v1/auth/login', ['correo' => 'a@campus.test', 'password' => 'mal'])
            ->assertStatus(401)->assertJsonPath('error_code', 'ERR_CREDENCIALES_INVALIDAS');
        Usuario::query()->update(['estado' => 'PENDIENTE']);
        $this->entrar()->assertStatus(401)->assertJsonPath('error_code', 'ERR_CUENTA_NO_ACTIVA');
    }

    public function test_me_requiere_token_y_logout_lo_invalida(): void
    {
        $this->usuario();
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $t = $this->entrar()->json('access_token');
        $this->withToken($t)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($t)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->withToken($t)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_limite_de_login_devuelve_429_en_el_contrato_api(): void
    {
        $this->usuario();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['correo' => 'a@campus.test', 'password' => 'incorrecta'])
                ->assertUnauthorized();
        }
        $this->entrar()->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('error_code', 'ERR_LIMITE_PETICIONES');
    }

    public function test_refresh_rota_y_la_reutilizacion_revoca_la_familia(): void
    {
        $this->usuario();
        $viejo = $this->entrar()->getCookie('refresh_token', false)->getValue();
        $h = ['X-Requested-With' => 'XMLHttpRequest'];

        $r = $this->withCredentials()->withUnencryptedCookie('refresh_token', $viejo)->postJson('/api/v1/auth/refresh', [], $h)->assertOk();
        $nuevo = $r->getCookie('refresh_token', false)->getValue();
        $this->assertNotSame($viejo, $nuevo);

        // Reutilizar el viejo = posible robo → 401 y la familia entera queda revocada
        $this->withCredentials()->withUnencryptedCookie('refresh_token', $viejo)->postJson('/api/v1/auth/refresh', [], $h)->assertStatus(401);
        $this->withCredentials()->withUnencryptedCookie('refresh_token', $nuevo)->postJson('/api/v1/auth/refresh', [], $h)->assertStatus(401);
    }

    public function test_refresh_exige_header_anti_csrf(): void
    {
        $this->usuario();
        $c = $this->entrar()->getCookie('refresh_token', false)->getValue();
        $this->withCredentials()->withUnencryptedCookie('refresh_token', $c)->postJson('/api/v1/auth/refresh')->assertStatus(400);
    }

    public function test_cambiar_clave_revoca_tokens_anteriores_y_entrega_sesion_nueva(): void
    {
        $this->freezeTime();
        $this->usuario();
        $viejo = $this->entrar()->json('access_token');

        $r = $this->withToken($viejo)->postJson('/api/v1/auth/cambiar-clave', [
            'password_actual' => self::CLAVE, 'password_nueva' => 'Otra-Clave-Valida-456!',
            'password_confirmacion' => 'Otra-Clave-Valida-456!',
        ])->assertOk();

        $tokens = app(\App\Services\TokenService::class);
        $this->assertSame($tokens->decodificarAccess($viejo)->iat, $tokens->decodificarAccess($r->json('access_token'))->iat);
        $this->withToken($viejo)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken($r->json('access_token'))->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_cambiar_clave_con_actual_incorrecta_es_422_no_401(): void
    {
        $this->usuario();
        $t = $this->entrar()->json('access_token');
        $this->withToken($t)->postJson('/api/v1/auth/cambiar-clave', [
            'password_actual' => 'incorrecta', 'password_nueva' => 'Otra-Clave-Valida-456!',
            'password_confirmacion' => 'Otra-Clave-Valida-456!',
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_CLAVE_ACTUAL_INCORRECTA');
    }

    public function test_rbac_devuelve_403_si_el_rol_no_corresponde(): void
    {
        Route::middleware(['api', 'jwt', 'rol:DOCENTE'])->get('/api/_rbac', fn () => ['ok' => true]);
        $this->usuario('ACTIVO', 'ESTUDIANTE');
        $t = $this->entrar()->json('access_token');
        $this->withToken($t)->getJson('/api/_rbac')->assertStatus(403)->assertJsonPath('error_code', 'ERR_SIN_PERMISO');
    }

    public function test_una_baja_corta_el_acceso_inmediatamente(): void
    {
        $u = $this->usuario();
        $t = $this->entrar()->json('access_token');
        $u->update(['estado' => 'INACTIVO']);
        $this->withToken($t)->getJson('/api/v1/auth/me')->assertStatus(401);
    }
}
