<?php

namespace Tests\Feature;

use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ST-05 · CU-05 Activar cuenta (GET /cuenta/validar-token y POST /cuenta/activar).
 * Cada DS-05.n del diseño de la Etapa 2 es una prueba.
 *
 * Diferencias conocidas con el diseño (bitácora de ajustes): rutas /cuenta/*, token vencido o usado responde
 * 410/409 en lugar de 401 ERR_TOKEN_UNICO_INVALIDO, y la política exige 12 caracteres (no 10).
 */
class St05ActivarCuentaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'CampusSegura#2026'; // 17 caracteres, cumple la política vigente

    protected function setUp(): void
    {
        parent::setUp();

        // Llaves temporales para el inicio de sesión posterior a la activación (misma técnica que AuthTest).
        $dir = sys_get_temp_dir().'/oidc-st05-'.uniqid();
        mkdir($dir);
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($k, $priv);
        file_put_contents("$dir/private.pem", $priv);
        file_put_contents("$dir/public.pem", openssl_pkey_get_details($k)['key']);
        config([
            'oidc.private_key_path' => "$dir/private.pem",
            'oidc.public_key_path' => "$dir/public.pem",
            'oidc.issuer' => 'http://localhost',
            'oidc.audience' => 'campus-api',
        ]);
    }

    private function pendiente(string $correo = 'pendiente_test@ues.edu.sv'): Usuario
    {
        $u = Usuario::create([
            'codigo' => 'P-'.random_int(10000, 99999),
            'nombres' => 'Pendiente',
            'apellidos' => 'Prueba',
            'correo' => $correo,
            'estado' => 'PENDIENTE',
        ]);
        $u->roles()->attach('ESTUDIANTE');

        return $u;
    }

    private function token(Usuario $u, $expira, string $tipo = 'ACTIVACION'): string
    {
        $plano = Str::random(64);
        TokenCuenta::create([
            'usuario_id' => $u->id,
            'tipo' => $tipo,
            'token_hash' => hash('sha256', $plano),
            'expira_en' => $expira,
        ]);

        return $plano;
    }

    private function activar(string $token, string $clave = self::CLAVE, ?string $confirmacion = null)
    {
        return $this->postJson('/api/v1/cuenta/activar', [
            'token' => $token,
            'password_nueva' => $clave,
            'password_confirmacion' => $confirmacion ?? $clave,
        ]);
    }

    /* ---------- DS-05.1 activación válida ---------- */

    public function test_ds_05_1_activacion_valida_deja_la_cuenta_activa_y_permite_iniciar_sesion(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));

        $this->activar($token)->assertOk();

        $u->refresh();
        $this->assertSame('ACTIVO', $u->estado);
        $this->assertNotNull($u->activado_en);
        $this->assertTrue(Hash::check(self::CLAVE, $u->password));
        $this->assertNotSame(self::CLAVE, $u->password, 'La clave se guarda con hash, nunca en claro.');
        $this->assertNotNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en);

        // CU-05 -> CU-01: con la clave recién definida ya se puede entrar.
        $this->postJson('/api/v1/auth/login', ['correo' => $u->correo, 'password' => self::CLAVE])
            ->assertOk()->assertJsonPath('usuario.estado', 'ACTIVO');
    }

    public function test_antes_de_activar_la_cuenta_pendiente_no_puede_iniciar_sesion(): void
    {
        $u = $this->pendiente();
        $this->token($u, now()->addHours(24));

        // El login responde 401 (no 403) para cuentas no activas; en ningún caso entrega un token.
        $this->postJson('/api/v1/auth/login', ['correo' => $u->correo, 'password' => self::CLAVE])
            ->assertStatus(401)->assertJsonMissingPath('access_token');
    }

    /* ---------- DS-05.2 reutilización ---------- */

    public function test_ds_05_2_reutilizar_el_token_responde_409_y_no_cambia_la_clave(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));

        $this->activar($token)->assertOk();
        $this->activar($token, 'OtraClave#2026yz')
            ->assertStatus(409)->assertJsonPath('error_code', 'ERR_TOKEN_USADO');

        $this->assertTrue(Hash::check(self::CLAVE, $u->fresh()->password));
    }

    /* ---------- DS-05.3 token vencido (frontera de 24 h) ---------- */

    public function test_ds_05_3_a_las_23h59_aun_vale_y_a_las_24h01_esta_vencido(): void
    {
        $vigente = $this->pendiente('vigente@ues.edu.sv');
        $vencido = $this->pendiente('vencido@ues.edu.sv');
        $tokenVigente = $this->token($vigente, now()->addHours(24));
        $tokenVencido = $this->token($vencido, now()->addHours(24));

        $this->travel(23)->hours();
        $this->travel(59)->minutes(); // acumulativo: 23 h 59 min desde la emisión
        $this->activar($tokenVigente)->assertOk();
        $this->assertSame('ACTIVO', $vigente->fresh()->estado);

        $this->travel(2)->minutes(); // 24 h 01 min
        $this->activar($tokenVencido)
            ->assertStatus(410)->assertJsonPath('error_code', 'ERR_TOKEN_EXPIRADO');
        $this->assertSame('PENDIENTE', $vencido->fresh()->estado);
        $this->assertNull($vencido->fresh()->password);
    }

    /* ---------- DS-05.4 clave débil ---------- */

    public function test_ds_05_4_clave_debil_responde_422_y_no_consume_el_token(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));

        $this->activar($token, 'debil')->assertStatus(422)->assertJsonPath('error_code', 'ERR_POLITICA_CLAVE');

        $this->assertSame('PENDIENTE', $u->fresh()->estado);
        $this->assertNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en);

        // El mismo enlace sigue sirviendo con una clave válida.
        $this->activar($token)->assertOk();
    }

    public function test_limite_de_la_politica_de_clave_11_rechaza_y_12_acepta(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));

        $this->activar($token, 'Abcdef#1234')->assertStatus(422);   // 11 caracteres
        $this->activar($token, 'Abcdef#12345')->assertOk();         // 12 caracteres
    }

    public function test_clave_sin_alguna_de_las_clases_exigidas_o_confirmacion_distinta_responde_422(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));

        foreach (['sinmayuscula#2026', 'SINMINUSCULA#2026', 'SinNumeros#abcdef', 'SinSimbolo2026abc'] as $clave) {
            $this->activar($token, $clave)->assertStatus(422)->assertJsonPath('error_code', 'ERR_POLITICA_CLAVE');
        }
        $this->activar($token, self::CLAVE, 'Distinta#2026xyz')->assertStatus(422);

        $this->assertNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en);
    }

    /* ---------- Tokens inválidos y estados de la cuenta ---------- */

    public function test_token_inexistente_manipulado_o_de_otro_tipo_responde_400(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));
        $manipulado = substr($token, 0, -1).($token[-1] === 'a' ? 'b' : 'a');
        $deRecuperacion = $this->token($u, now()->addMinutes(30), 'RECUPERACION');

        foreach ([$manipulado, Str::random(64), $deRecuperacion] as $malo) {
            $this->activar($malo)->assertStatus(400)->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');
        }
        $this->assertSame('PENDIENTE', $u->fresh()->estado);
    }

    public function test_payload_sin_token_o_con_token_corto_responde_422_de_token_no_de_politica(): void
    {
        // D-02: antes salía ERR_POLITICA_CLAVE con un mensaje sobre la contraseña, aunque la clave fuera buena.
        $this->postJson('/api/v1/cuenta/activar', [
            'password_nueva' => self::CLAVE, 'password_confirmacion' => self::CLAVE,
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION')->assertJsonStructure(['detalle' => ['token']]);

        $this->activar('corto')->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION');
        $this->activar('corto', 'debil')->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION');
    }

    public function test_cuenta_dada_de_baja_antes_de_activar_no_se_reactiva_con_el_enlace(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));
        $u->update(['estado' => 'INACTIVO']);

        $this->activar($token)->assertStatus(409)->assertJsonPath('error_code', 'ERR_CUENTA_NO_PENDIENTE');

        $u->refresh();
        $this->assertSame('INACTIVO', $u->estado);
        $this->assertNull($u->password);
        $this->assertNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en, 'El rechazo hace rollback.');
    }

    /* ---------- GET /cuenta/validar-token (la PWA lo usa antes de mostrar el formulario) ---------- */

    public function test_validar_token_vigente_devuelve_solo_lo_necesario(): void
    {
        $u = $this->pendiente();
        $token = $this->token($u, now()->addHours(24));

        $r = $this->getJson('/api/v1/cuenta/validar-token?'.http_build_query(['token' => $token, 'tipo' => 'ACTIVACION']))
            ->assertOk()->assertJsonPath('valido', true);

        $this->assertEqualsCanonicalizing(['valido', 'expira_en', 'usuario'], array_keys($r->json()));
        $this->assertEqualsCanonicalizing(['nombres', 'correo'], array_keys($r->json('usuario')));
    }

    public function test_validar_token_usado_vencido_o_de_otro_tipo_se_rechaza(): void
    {
        $u = $this->pendiente();
        $usado = $this->token($u, now()->addHours(24));
        $this->activar($usado)->assertOk();

        $otro = $this->pendiente('otro@ues.edu.sv');
        $vencido = $this->token($otro, now()->subMinute());

        $q = fn (string $t, string $tipo) => '/api/v1/cuenta/validar-token?'.http_build_query(['token' => $t, 'tipo' => $tipo]);

        $this->getJson($q($usado, 'ACTIVACION'))->assertStatus(409)->assertJsonPath('error_code', 'ERR_TOKEN_USADO');
        $this->getJson($q($vencido, 'ACTIVACION'))->assertStatus(410)->assertJsonPath('error_code', 'ERR_TOKEN_EXPIRADO');
        $this->getJson($q($vencido, 'RECUPERACION'))->assertStatus(400)->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');
        $this->getJson($q(Str::random(64), 'OTRO'))->assertStatus(422);
    }
}
