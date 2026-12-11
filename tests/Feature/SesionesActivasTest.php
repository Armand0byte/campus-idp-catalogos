<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** RF-12 · GET /api/v1/auth/sesiones: una fila por dispositivo, con «esta sesión» marcada. */
class SesionesActivasTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-Valida-123!';

    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir().'/oidc-ses-'.uniqid();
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

    private function usuario(string $correo = 'a@campus.test', string $codigo = 'T-001'): Usuario
    {
        $u = Usuario::create(['codigo' => $codigo, 'correo' => $correo, 'nombres' => 'A', 'apellidos' => 'B',
            'password' => Hash::make(self::CLAVE), 'estado' => 'ACTIVO']);
        $u->roles()->attach('DOCENTE');

        return $u;
    }

    /** @return array{0:string,1:string} access token y valor de la cookie de refresh */
    private function entrar(string $correo = 'a@campus.test', string $agente = 'Firefox/130 (Linux)', string $ip = '10.0.0.5'): array
    {
        $r = $this->withHeaders(['User-Agent' => $agente])->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/auth/login', ['correo' => $correo, 'password' => self::CLAVE])->assertOk();

        return [$r->json('access_token'), $r->getCookie('refresh_token', false)->getValue()];
    }

    private function listar(string $token, ?string $cookie = null)
    {
        $t = $this->withToken($token);
        if ($cookie !== null) {
            $t = $t->withCredentials()->withUnencryptedCookie('refresh_token', $cookie);
        }

        return $t->getJson('/api/v1/auth/sesiones');
    }

    public function test_lista_una_sesion_por_dispositivo_y_marca_la_actual(): void
    {
        $this->usuario();
        [$tokenA, $cookieA] = $this->entrar(agente: 'Firefox/130 (Linux)', ip: '10.0.0.5');
        [, $cookieB] = $this->entrar(agente: 'Chrome/128 (Android)', ip: '10.0.0.9');

        $r = $this->listar($tokenA, $cookieA)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'iniciada_en', 'ultimo_uso_en', 'ip', 'dispositivo', 'actual']]]);

        $actuales = collect($r->json('data'))->where('actual', true);
        $this->assertCount(1, $actuales);
        $this->assertSame('Firefox/130 (Linux)', $actuales->first()['dispositivo']);
        $this->assertSame('10.0.0.5', $actuales->first()['ip']);
        $this->assertSame(['Chrome/128 (Android)'], collect($r->json('data'))->where('actual', false)->pluck('dispositivo')->all());
        $this->assertNotSame($cookieA, $cookieB);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
    }

    public function test_sin_cookie_ninguna_sesion_se_marca_como_actual(): void
    {
        $this->usuario();
        [$token] = $this->entrar();

        $r = $this->listar($token)->assertOk()->assertJsonCount(1, 'data');
        $this->assertFalse($r->json('data.0.actual'));
    }

    public function test_rotar_el_refresh_no_duplica_la_sesion_y_conserva_su_inicio(): void
    {
        $this->usuario();
        [, $cookie] = $this->entrar();
        // `travel()` no mueve la hora que valida la librería JWT: se envejece el primer refresh en la BD.
        RefreshToken::query()->update(['created_at' => now()->subHours(2)]);

        $rot = $this->withCredentials()->withUnencryptedCookie('refresh_token', $cookie)
            ->postJson('/api/v1/auth/refresh', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(2, RefreshToken::count(), 'La rotación crea un token nuevo en la misma familia.');

        $r = $this->listar($rot->json('access_token'), $rot->getCookie('refresh_token', false)->getValue())
            ->assertOk()->assertJsonCount(1, 'data');
        $this->assertTrue($r->json('data.0.actual'));
        $this->assertEqualsWithDelta(2 * 3600, strtotime($r->json('data.0.ultimo_uso_en')) - strtotime($r->json('data.0.iniciada_en')), 5);
    }

    public function test_cerrar_un_dispositivo_lo_quita_de_la_lista(): void
    {
        $this->usuario();
        [$tokenA, $cookieA] = $this->entrar(agente: 'Firefox/130');
        [, $cookieB] = $this->entrar(agente: 'Chrome/128');

        $this->withCredentials()->withUnencryptedCookie('refresh_token', $cookieB)->postJson('/api/v1/auth/logout')->assertNoContent();

        $r = $this->listar($tokenA, $cookieA)->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Firefox/130', $r->json('data.0.dispositivo'));
    }

    public function test_cambiar_la_clave_cierra_las_demas_sesiones_y_deja_solo_la_nueva(): void
    {
        $this->usuario();
        [$token] = $this->entrar(agente: 'Firefox/130');
        $this->entrar(agente: 'Chrome/128');

        $nueva = 'OtraClave#2026xy';
        $cambio = $this->withToken($token)->postJson('/api/v1/auth/cambiar-clave', [
            'password_actual' => self::CLAVE, 'password_nueva' => $nueva, 'password_confirmacion' => $nueva,
        ])->assertOk();

        $this->listar($cambio->json('access_token'), $cambio->getCookie('refresh_token', false)->getValue())
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.actual', true);
    }

    public function test_las_sesiones_expiradas_no_se_listan(): void
    {
        $this->usuario();
        $this->entrar(agente: 'Firefox/130');
        RefreshToken::query()->update(['expira_en' => now()->subMinute()]);
        [$token] = $this->entrar(agente: 'Safari/17');

        $r = $this->listar($token)->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Safari/17', $r->json('data.0.dispositivo'));
    }

    public function test_cada_persona_ve_solo_sus_sesiones(): void
    {
        $this->usuario('a@campus.test', 'T-001');
        $this->usuario('b@campus.test', 'T-002');
        [$tokenA] = $this->entrar('a@campus.test', 'Firefox/130');
        $this->entrar('b@campus.test', 'Chrome/128');
        $this->entrar('b@campus.test', 'Edge/128');

        $this->listar($tokenA)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.dispositivo', 'Firefox/130');
    }

    public function test_exige_sesion_valida(): void
    {
        $this->getJson('/api/v1/auth/sesiones')->assertStatus(401);

        $this->usuario();
        [$token] = $this->entrar();
        $this->withToken($token)->postJson('/api/v1/auth/logout-all')->assertNoContent();
        $this->withToken($token)->getJson('/api/v1/auth/sesiones')->assertStatus(401);
    }
}
