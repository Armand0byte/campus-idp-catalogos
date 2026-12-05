<?php

namespace App\Jobs;

use App\Adapters\Correo\NotificadorCorreoInterface;
use App\Mail\RecuperarClaveMail;
use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnviarCorreoRecuperacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [10, 30, 120];

    public function __construct(
        public readonly string $usuarioId,
        public readonly string $correo,
        public readonly string $nombres
    ) {}

    public function handle(
        CuentaCicloVidaService $cuentas,
        NotificadorCorreoInterface $notificador
    ): void {
        $usuario = Usuario::find($this->usuarioId);

        if (! $usuario || $usuario->estado !== 'ACTIVO') {
            Log::info('Correo de recuperación omitido: el usuario no existe o ya no está ACTIVO.', [
                'usuario_id' => $this->usuarioId,
            ]);

            return;
        }

        $ttl = (int) config('notificaciones.ttl.recuperacion');
        $tokenPlano = $cuentas->generarToken($usuario, 'RECUPERACION', now()->addMinutes($ttl));

        $mail = new RecuperarClaveMail($usuario, $tokenPlano, $ttl);

        $notificador->enviar($this->correo, $mail->envelope()->subject, $mail->render());
    }
}
