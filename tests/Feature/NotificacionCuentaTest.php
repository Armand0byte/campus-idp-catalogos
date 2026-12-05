<?php

namespace Tests\Feature;

use App\Adapters\Correo\NotificadorCorreoInterface;
use App\Jobs\EnviarCorreoActivacionJob;
use App\Jobs\EnviarCorreoRecuperacionJob;
use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
use App\Services\NotificacionCuentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class NotificacionCuentaTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $estado = 'PENDIENTE'): Usuario
    {
        return Usuario::create([
            'codigo' => 'EST-'.random_int(10000, 99999),
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'correo' => 'ana'.random_int(1000, 9999).'@campus.edu',
            'password' => $estado === 'ACTIVO' ? Hash::make('ClaveInicial#2026') : null,
            'rol' => 'ESTUDIANTE',
            'estado' => $estado,
        ]);
    }

    /**
     * Notificador que guarda lo que se le pide enviar, sin tocar SMTP ni la API.
     */
    private function notificadorFalso(): NotificadorCorreoInterface
    {
        return new class implements NotificadorCorreoInterface
        {
            public array $enviados = [];

            public function enviar(
                string $destinatario,
                string $asunto,
                string $contenidoHtml,
                string $contenidoTexto = ''
            ): void {
                $this->enviados[] = compact('destinatario', 'asunto', 'contenidoHtml');
            }
        };
    }

    public function test_programar_activacion_encola_el_job_en_su_cola_y_tras_el_commit(): void
    {
        Bus::fake();
        $usuario = $this->crearUsuario();

        app(NotificacionCuentaService::class)
            ->programarActivacion($usuario->id, $usuario->correo, $usuario->nombres);

        Bus::assertDispatched(
            EnviarCorreoActivacionJob::class,
            fn ($job) => $job->usuarioId === $usuario->id
                && $job->correo === $usuario->correo
                && $job->nombres === $usuario->nombres
                && $job->queue === 'correos-activacion'
                && $job->afterCommit === true
        );
    }

    public function test_emitir_activacion_del_servicio_usa_el_mismo_camino(): void
    {
        Bus::fake();
        $usuario = $this->crearUsuario();

        app(CuentaCicloVidaService::class)->emitirActivacion($usuario);

        Bus::assertDispatched(
            EnviarCorreoActivacionJob::class,
            fn ($job) => $job->usuarioId === $usuario->id && $job->queue === 'correos-activacion'
        );
    }

    public function test_el_job_de_activacion_emite_el_token_y_envia_el_enlace(): void
    {
        $usuario = $this->crearUsuario();
        $notificador = $this->notificadorFalso();

        (new EnviarCorreoActivacionJob($usuario->id, $usuario->correo, $usuario->nombres))
            ->handle(app(CuentaCicloVidaService::class), $notificador);

        $this->assertCount(1, $notificador->enviados);
        $this->assertSame($usuario->correo, $notificador->enviados[0]['destinatario']);
        $this->assertSame('Activa tu cuenta institucional - Campus IdP', $notificador->enviados[0]['asunto']);

        // El enlace lleva el token en claro y en BD solo queda su hash
        $this->assertSame(1, preg_match('#/activar\?token=([A-Za-z0-9]{64})#', $notificador->enviados[0]['contenidoHtml'], $m));
        $this->assertDatabaseHas('tokens_cuenta', [
            'usuario_id' => $usuario->id,
            'tipo' => 'ACTIVACION',
            'token_hash' => hash('sha256', $m[1]),
        ]);
    }

    public function test_el_job_de_activacion_no_envia_si_el_usuario_ya_no_esta_pendiente(): void
    {
        $usuario = $this->crearUsuario('ACTIVO');
        $notificador = $this->notificadorFalso();

        (new EnviarCorreoActivacionJob($usuario->id, $usuario->correo, $usuario->nombres))
            ->handle(app(CuentaCicloVidaService::class), $notificador);

        $this->assertCount(0, $notificador->enviados);
        $this->assertDatabaseCount('tokens_cuenta', 0);
    }

    public function test_el_job_de_recuperacion_envia_el_enlace_solo_a_cuentas_activas(): void
    {
        $activo = $this->crearUsuario('ACTIVO');
        $pendiente = $this->crearUsuario('PENDIENTE');
        $notificador = $this->notificadorFalso();
        $cuentas = app(CuentaCicloVidaService::class);

        (new EnviarCorreoRecuperacionJob($pendiente->id, $pendiente->correo, $pendiente->nombres))
            ->handle($cuentas, $notificador);
        $this->assertCount(0, $notificador->enviados);

        (new EnviarCorreoRecuperacionJob($activo->id, $activo->correo, $activo->nombres))
            ->handle($cuentas, $notificador);

        $this->assertCount(1, $notificador->enviados);
        $this->assertSame($activo->correo, $notificador->enviados[0]['destinatario']);
        $this->assertSame(1, preg_match('#/restablecer\?token=([A-Za-z0-9]{64})#', $notificador->enviados[0]['contenidoHtml'], $m));
        $this->assertDatabaseHas('tokens_cuenta', [
            'usuario_id' => $activo->id,
            'tipo' => 'RECUPERACION',
            'token_hash' => hash('sha256', $m[1]),
        ]);
    }

    public function test_la_activacion_se_limita_a_20_por_minuto_con_cola_redis(): void
    {
        config(['queue.default' => 'redis']);
        $job = new EnviarCorreoActivacionJob('id', 'ana@campus.edu', 'Ana');

        $middleware = $job->middleware();
        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(RateLimitedWithRedis::class, $middleware[0]);

        // El tope que registra AppServiceProvider para ese limitador
        $limite = RateLimiter::limiter('correos-activacion')($job);
        $this->assertSame(20, $limite->maxAttempts);
        $this->assertSame(60, $limite->decaySeconds);
    }

    public function test_el_limite_es_configurable_por_entorno(): void
    {
        config(['notificaciones.limite_activaciones_por_minuto' => 5]);

        $limite = RateLimiter::limiter('correos-activacion')(new EnviarCorreoActivacionJob('id', 'a@campus.edu', 'A'));

        $this->assertSame(5, $limite->maxAttempts);
    }

    public function test_con_cola_sync_no_se_limita_para_no_perder_correos(): void
    {
        config(['queue.default' => 'sync']);

        $this->assertSame([], (new EnviarCorreoActivacionJob('id', 'ana@campus.edu', 'Ana'))->middleware());
    }

    public function test_ser_limitado_no_agota_los_reintentos_del_job(): void
    {
        $job = new EnviarCorreoActivacionJob('id', 'ana@campus.edu', 'Ana');

        // Sin `$tries`: el job vive hasta retryUntil() y solo falla tras 3 excepciones reales
        $this->assertFalse(property_exists($job, 'tries'));
        $this->assertSame(3, $job->maxExceptions);
        $this->assertTrue($job->retryUntil()->greaterThan(now()->addHours(11)));
    }
}
