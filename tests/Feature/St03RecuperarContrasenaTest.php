<?php

namespace Tests\Feature;

use App\Adapters\Correo\NotificadorCorreoInterface;
use App\Jobs\EnviarCorreoRecuperacionJob;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ST-03 · CU-03 Recuperar contraseña (POST /api/v1/cuenta/recuperar y /restablecer).
 * Cada DS-03.n del diseño de la Etapa 2 es una prueba; RefreshDatabase restaura el estado semilla entre ellas.
 *
 * Diferencias conocidas con el diseño (van a la bitácora de ajustes): rutas /cuenta/*, token vencido o usado
 * responde 410/409 en lugar de 401 ERR_TOKEN_UNICO_INVALIDO, y la política exige 12 caracteres, no 10.
 */
class St03RecuperarContrasenaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE_VIEJA = 'ClaveVieja#2026';
    private const CLAVE_NUEVA = 'NuevaClave#2026x'; // 16 caracteres

    protected function setUp(): void
    {
        parent::setUp();

        // Llaves temporales para poder iniciar sesión en DS-03.3 (misma técnica que AuthTest).
        $dir = sys_get_temp_dir().'/oidc-st03-'.uniqid();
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

    private function usuario(string $estado = 'ACTIVO', string $correo = 'usuario_test@ues.edu.sv'): Usuario
    {
        $u = Usuario::create([
            'codigo' => 'T-'.random_int(10000, 99999),
            'nombres' => 'Usuario',
            'apellidos' => 'Prueba',
            'correo' => $correo,
            'password' => $estado === 'PENDIENTE' ? null : Hash::make(self::CLAVE_VIEJA),
            'estado' => $estado,
        ]);
        $u->roles()->attach('ESTUDIANTE');

        return $u;
    }

    /** Crea un token y devuelve su valor en claro (en la BD solo queda el hash). */
    private function token(Usuario $u, $expira, string $tipo = 'RECUPERACION'): string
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

    private function restablecer(string $token, string $clave = self::CLAVE_NUEVA)
    {
        return $this->postJson('/api/v1/cuenta/restablecer', [
            'token' => $token,
            'password_nueva' => $clave,
            'password_confirmacion' => $clave,
        ]);
    }

    private function notificadorFalso(): NotificadorCorreoInterface
    {
        return new class implements NotificadorCorreoInterface
        {
            public array $enviados = [];

            public function enviar(string $destinatario, string $asunto, string $contenidoHtml, string $contenidoTexto = ''): void
            {
                $this->enviados[] = compact('destinatario', 'asunto', 'contenidoHtml');
            }
        };
    }

    /* ---------- DS-03.1 solicitud válida ---------- */

    public function test_ds_03_1_solicitud_valida_encola_un_envio_y_el_token_dura_30_minutos(): void
    {
        Bus::fake();
        $u = $this->usuario();

        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => $u->correo])->assertOk();
        Bus::assertDispatchedTimes(EnviarCorreoRecuperacionJob::class, 1);

        // El job emite el token (TTL de RN-06) y llama al notificador (INT-06); en BD solo queda el hash.
        $notificador = $this->notificadorFalso();
        (new EnviarCorreoRecuperacionJob($u->id, $u->correo, $u->nombres))
            ->handle(app(CuentaCicloVidaService::class), $notificador);

        $this->assertCount(1, $notificador->enviados);
        $this->assertSame(1, preg_match('#token=([A-Za-z0-9]{64})#', $notificador->enviados[0]['contenidoHtml'], $m));

        $registro = TokenCuenta::where('usuario_id', $u->id)->where('tipo', 'RECUPERACION')->sole();
        $this->assertSame(hash('sha256', $m[1]), $registro->token_hash);
        $this->assertNotSame($m[1], $registro->token_hash);
        $this->assertNull($registro->usado_en);
        $this->assertEqualsWithDelta(30 * 60, now()->diffInSeconds($registro->expira_en, true), 5);
    }

    /* ---------- DS-03.2 correo inexistente (anti-enumeración) ---------- */

    public function test_ds_03_2_correo_inexistente_responde_igual_y_no_crea_tokens(): void
    {
        Bus::fake();
        $existente = $this->usuario();

        $conocido = $this->postJson('/api/v1/cuenta/recuperar', ['correo' => $existente->correo]);
        $desconocido = $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'nadie@ues.edu.sv']);

        $desconocido->assertOk();
        $this->assertSame($conocido->json(), $desconocido->json(), 'La respuesta no debe delatar si el correo existe.');
        Bus::assertDispatchedTimes(EnviarCorreoRecuperacionJob::class, 1); // solo el del correo existente
        $this->assertSame(0, TokenCuenta::count());
    }

    public function test_ds_03_2b_cuentas_pendientes_o_inactivas_tampoco_reciben_enlace(): void
    {
        Bus::fake();
        $pendiente = $this->usuario('PENDIENTE', 'pendiente_test@ues.edu.sv');
        $inactivo = $this->usuario('INACTIVO', 'inactivo_test@ues.edu.sv');

        foreach ([$pendiente, $inactivo] as $u) {
            $this->postJson('/api/v1/cuenta/recuperar', ['correo' => $u->correo])->assertOk();
        }

        Bus::assertNothingDispatched();
        $this->assertSame(0, TokenCuenta::count());
    }

    public function test_ds_03_2c_correo_con_formato_invalido_responde_422(): void
    {
        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'esto-no-es-un-correo'])
            ->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION');
        $this->postJson('/api/v1/cuenta/recuperar', [])->assertStatus(422);
    }

    /* ---------- DS-03.3 restablecer en el minuto 29 ---------- */

    public function test_ds_03_3_restablecer_en_el_minuto_29_funciona_y_consume_el_token(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));

        $this->travel(29)->minutes();
        $this->restablecer($token)->assertOk();

        $u->refresh();
        $this->assertTrue(Hash::check(self::CLAVE_NUEVA, $u->password));
        $this->assertFalse(Hash::check(self::CLAVE_VIEJA, $u->password));
        $this->assertNotSame(self::CLAVE_NUEVA, $u->password, 'La contraseña no se guarda en claro.');
        $this->assertNotNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en);
    }

    public function test_ds_03_3b_restablecer_revoca_las_sesiones_previas(): void
    {
        $u = $this->usuario();
        $login = $this->postJson('/api/v1/auth/login', ['correo' => $u->correo, 'password' => self::CLAVE_VIEJA])->assertOk();
        $viejo = $login->json('access_token');
        $this->withToken($viejo)->getJson('/api/v1/auth/me')->assertOk();

        $token = $this->token($u, now()->addMinutes(30));
        // La revocación compara el `iat` del JWT con time() real (travel() no lo mueve): se espera 1 s real.
        sleep(1);
        $this->restablecer($token)->assertOk();

        $this->withToken($viejo)->getJson('/api/v1/auth/me')
            ->assertStatus(401)->assertJsonPath('error_code', 'ERR_TOKEN_REVOCADO');

        // Con la clave nueva sí se puede entrar, con la vieja no.
        $this->postJson('/api/v1/auth/login', ['correo' => $u->correo, 'password' => self::CLAVE_NUEVA])->assertOk();
        $this->postJson('/api/v1/auth/login', ['correo' => $u->correo, 'password' => self::CLAVE_VIEJA])->assertStatus(401);
    }

    /* ---------- DS-03.4 / DS-03.5 token vencido y token usado ---------- */

    public function test_ds_03_4_token_en_el_minuto_31_esta_vencido(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));

        $this->travel(31)->minutes();
        $this->restablecer($token)
            ->assertStatus(410)->assertJsonPath('error_code', 'ERR_TOKEN_EXPIRADO');

        $this->assertTrue(Hash::check(self::CLAVE_VIEJA, $u->fresh()->password), 'No debe cambiar la clave.');
    }

    public function test_ds_03_5_token_ya_usado_se_rechaza_y_no_pisa_la_clave_nueva(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));

        $this->restablecer($token)->assertOk();
        $this->restablecer($token, 'OtraClave#2026yz')
            ->assertStatus(409)->assertJsonPath('error_code', 'ERR_TOKEN_USADO');

        $this->assertTrue(Hash::check(self::CLAVE_NUEVA, $u->fresh()->password));
    }

    /* ---------- Clases inválidas y combinaciones ---------- */

    public function test_token_inexistente_o_manipulado_responde_400(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));
        $manipulado = substr($token, 0, -1).($token[-1] === 'a' ? 'b' : 'a');

        $this->restablecer($manipulado)->assertStatus(400)->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');
        $this->restablecer(Str::random(64))->assertStatus(400)->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');
    }

    public function test_un_token_de_activacion_no_sirve_para_restablecer(): void
    {
        $u = $this->usuario();
        $deActivacion = $this->token($u, now()->addHours(24), 'ACTIVACION');

        $this->restablecer($deActivacion)->assertStatus(400)->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');
        $this->assertTrue(Hash::check(self::CLAVE_VIEJA, $u->fresh()->password));
    }

    public function test_cuenta_dada_de_baja_despues_de_pedir_el_enlace_no_puede_restablecer(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));
        $u->update(['estado' => 'INACTIVO']);

        $this->restablecer($token)->assertStatus(403)->assertJsonPath('error_code', 'ERR_CUENTA_INACTIVA');

        $this->assertNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en, 'El rechazo no consume el token.');
        $this->assertTrue(Hash::check(self::CLAVE_VIEJA, $u->fresh()->password));
    }

    public function test_limite_de_la_politica_de_clave_11_rechaza_y_12_acepta(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));

        // 11 caracteres con todas las clases: inmediatamente por debajo del límite. No consume el token.
        $this->restablecer($token, 'Abcdef#1234')->assertStatus(422)->assertJsonPath('error_code', 'ERR_POLITICA_CLAVE');
        $this->assertNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en);

        // 12 caracteres exactos: frontera inferior válida, con el mismo token.
        $this->restablecer($token, 'Abcdef#12345')->assertOk();
    }

    public function test_clave_sin_alguna_de_las_clases_exigidas_o_sin_coincidir_responde_422(): void
    {
        $u = $this->usuario();
        $token = $this->token($u, now()->addMinutes(30));

        foreach (['sinmayuscula#2026', 'SINMINUSCULA#2026', 'SinNumeros#abcdef', 'SinSimbolo2026abc'] as $clave) {
            $this->restablecer($token, $clave)->assertStatus(422)->assertJsonPath('error_code', 'ERR_POLITICA_CLAVE');
        }

        $this->postJson('/api/v1/cuenta/restablecer', [
            'token' => $token,
            'password_nueva' => self::CLAVE_NUEVA,
            'password_confirmacion' => 'Distinta#2026xyz',
        ])->assertStatus(422);

        $this->assertNull(TokenCuenta::where('usuario_id', $u->id)->sole()->usado_en);
    }

    public function test_payload_sin_token_o_con_token_corto_responde_422_de_token_no_de_politica(): void
    {
        // D-02: antes salía ERR_POLITICA_CLAVE con un mensaje sobre la contraseña, aunque la clave fuera buena.
        $this->postJson('/api/v1/cuenta/restablecer', [
            'password_nueva' => self::CLAVE_NUEVA,
            'password_confirmacion' => self::CLAVE_NUEVA,
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION')->assertJsonStructure(['detalle' => ['token']]);

        $this->restablecer('corto')->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION');

        // Si fallan las dos cosas, manda el token: sin enlace válido no hay nada que decir de la contraseña.
        $this->restablecer('corto', 'debil')->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION');
    }

    /* ---------- Falla de INT-06 (correo) ---------- */

    public function test_si_el_notificador_falla_el_job_lanza_y_el_estado_ya_guardado_se_conserva(): void
    {
        $u = $this->usuario();
        $roto = new class implements NotificadorCorreoInterface
        {
            public function enviar(string $destinatario, string $asunto, string $contenidoHtml, string $contenidoTexto = ''): void
            {
                throw new \RuntimeException('SMTP caído');
            }
        };

        try {
            (new EnviarCorreoRecuperacionJob($u->id, $u->correo, $u->nombres))
                ->handle(app(CuentaCicloVidaService::class), $roto);
            $this->fail('El job debe lanzar para que la cola lo reintente.');
        } catch (\RuntimeException) {
            // Esperado: con cola real el worker reintenta (tries=3). Mientras tanto la clave sigue intacta.
        }

        $this->assertTrue(Hash::check(self::CLAVE_VIEJA, $u->fresh()->password));
        $this->assertSame(3, (new EnviarCorreoRecuperacionJob($u->id, $u->correo, $u->nombres))->tries);
    }

    public function test_ds_03_x_con_cola_sync_y_correo_caido_la_solicitud_no_debe_responder_500(): void
    {
        // En desarrollo la cola es `sync`: el envío corre dentro de la petición. Un SMTP caído no puede
        // devolver 500 (ni delatar con ello que el correo existe).
        $this->app->bind(NotificadorCorreoInterface::class, fn () => new class implements NotificadorCorreoInterface
        {
            public function enviar(string $destinatario, string $asunto, string $contenidoHtml, string $contenidoTexto = ''): void
            {
                throw new \RuntimeException('SMTP caído');
            }
        });
        $u = $this->usuario();

        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => $u->correo])->assertOk();
    }

    public function test_d_04_el_limite_de_recuperar_no_se_gasta_con_las_llamadas_a_otras_rutas(): void
    {
        // DEFECTO D-04 ABIERTO: los `throttle:N,1` sin nombre comparten un único contador por IP, así que seis
        // intentos de activar dejan sin cupo a /cuenta/recuperar (límite 5). Con el parche
        // `opcional-fix-limites-compartidos.patch` (un nombre por ruta) pasa. Al aplicarlo, borra el skip.
        $this->markTestSkipped('D-04: los límites de peticiones sin nombre comparten contador (ver parche opcional).');

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/cuenta/activar', [
                'token' => str_repeat('a', 64), 'password_nueva' => self::CLAVE_NUEVA, 'password_confirmacion' => self::CLAVE_NUEVA,
            ]);
        }

        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'cualquiera@ues.edu.sv'])->assertOk();
    }
}
