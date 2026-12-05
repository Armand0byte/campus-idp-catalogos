<?php

namespace App\Jobs;

use App\Adapters\Correo\NotificadorCorreoInterface;
use App\Mail\ActivarCuentaMail;
use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnviarCorreoActivacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Un job liberado por el límite de envíos cuenta como intento, así que no se usa `$tries`:
     * el job se reintenta hasta `retryUntil()` y solo falla tras 3 excepciones reales (SMTP, API).
     */
    public int $maxExceptions = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $usuarioId,
        public readonly string $correo,
        public readonly string $nombres
    ) {}

    /**
     * 12 h alcanzan para unos 14 400 correos al ritmo de 20 por minuto.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(12);
    }

    /**
     * Protege el servidor de correo durante cargas CSV masivas (límite en AppServiceProvider).
     *
     * Con la cola `sync` no hay reencolado: un job liberado se perdería. Por eso allí no se limita.
     */
    public function middleware(): array
    {
        if (config('queue.default') === 'sync') {
            return [];
        }

        return [new RateLimitedWithRedis('correos-activacion')];
    }

    public function handle(
        CuentaCicloVidaService $cuentas,
        NotificadorCorreoInterface $notificador
    ): void {
        $usuario = Usuario::find($this->usuarioId);

        // Entre programar y ejecutar el usuario pudo activarse, darse de baja o borrarse.
        if (! $usuario || $usuario->estado !== 'PENDIENTE') {
            Log::info('Correo de activación omitido: el usuario no existe o ya no está PENDIENTE.', [
                'usuario_id' => $this->usuarioId,
            ]);

            return;
        }

        $ttl = (int) config('notificaciones.ttl.activacion');
        $tokenPlano = $cuentas->generarToken($usuario, 'ACTIVACION', now()->addMinutes($ttl));

        $mail = new ActivarCuentaMail($usuario, $tokenPlano, max(1, intdiv($ttl, 60)));

        $notificador->enviar($this->correo, $mail->envelope()->subject, $mail->render());
    }
}
