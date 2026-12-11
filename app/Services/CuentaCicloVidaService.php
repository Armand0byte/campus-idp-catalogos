<?php

namespace App\Services;

use App\Events\ContrasenaRestablecida;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CuentaCicloVidaService
{
    public function __construct(private readonly NotificacionCuentaService $notificaciones) {}

    /**
     * La vigencia del enlace sale de config('notificaciones.ttl.activacion').
     */
    public function emitirActivacion(Usuario $usuario): void
    {
        $this->notificaciones->programarActivacion($usuario->id, $usuario->correo, $usuario->nombres);
    }

    public function solicitarRecuperacion(string $correo): void
    {
        $usuario = Usuario::whereRaw('LOWER(correo) = ?', [strtolower(trim($correo))])->first();

        // Anti-enumeración: si no existe o no está ACTIVO, retornamos en silencio
        if (! $usuario || $usuario->estado !== 'ACTIVO') {
            return;
        }

        // Con cola `sync` el envío corre dentro de la petición: un SMTP caído no puede devolver 500
        // (ni delatar que el correo existe). Con cola real el job se reintenta solo.
        try {
            $this->notificaciones->programarRecuperacion($usuario->id, $usuario->correo, $usuario->nombres);
        } catch (\Throwable $e) {
            Log::warning('No se pudo programar el correo de recuperación.', [
                'usuario_id' => $usuario->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function validarToken(string $tokenPlano, string $tipo): TokenCuenta
    {
        $hash = hash('sha256', $tokenPlano);

        $registro = TokenCuenta::with('usuario')
            ->where('token_hash', $hash)
            ->where('tipo', $tipo)
            ->first();

        if (! $registro) {
            throw new HttpException(400, 'ERR_TOKEN_INVALIDO');
        }

        if ($registro->usado_en !== null) {
            throw new HttpException(409, 'ERR_TOKEN_USADO');
        }

        if ($registro->expira_en->isPast()) {
            throw new HttpException(410, 'ERR_TOKEN_EXPIRADO');
        }

        // Mismo criterio que activarCuenta(): no mostrar el formulario a una cuenta dada de baja.
        if ($tipo === 'ACTIVACION' && $registro->usuario->estado !== 'PENDIENTE') {
            throw new HttpException(409, 'ERR_CUENTA_NO_PENDIENTE');
        }

        return $registro;
    }

    public function activarCuenta(string $tokenPlano, string $nuevaClave): Usuario
    {
        return DB::transaction(function () use ($tokenPlano, $nuevaClave) {
            $hash = hash('sha256', $tokenPlano);

            $registro = TokenCuenta::where('token_hash', $hash)
                ->where('tipo', 'ACTIVACION')
                ->lockForUpdate()
                ->first();

            $this->asegurarVigencia($registro);

            $usuario = Usuario::where('id', $registro->usuario_id)->lockForUpdate()->firstOrFail();

            // Una cuenta dada de baja (CU-06) no se reactiva con un enlace que el job emitió después de la baja.
            if ($usuario->estado !== 'PENDIENTE') {
                throw new HttpException(409, 'ERR_CUENTA_NO_PENDIENTE');
            }

            $usuario->update([
                'password' => Hash::make($nuevaClave),
                'estado' => 'ACTIVO',
                'activado_en' => now(),
            ]);

            $registro->update(['usado_en' => now()]);

            return $usuario;
        });
    }

    public function restablecerClave(string $tokenPlano, string $nuevaClave): Usuario
    {
        $usuario = DB::transaction(function () use ($tokenPlano, $nuevaClave) {
            $hash = hash('sha256', $tokenPlano);

            $registro = TokenCuenta::where('token_hash', $hash)
                ->where('tipo', 'RECUPERACION')
                ->lockForUpdate()
                ->first();

            $this->asegurarVigencia($registro);

            $usuario = Usuario::where('id', $registro->usuario_id)->lockForUpdate()->firstOrFail();

            if ($usuario->estado !== 'ACTIVO') {
                throw new HttpException(403, 'ERR_CUENTA_INACTIVA');
            }

            $usuario->update([
                'password' => Hash::make($nuevaClave),
            ]);

            $registro->update(['usado_en' => now()]);

            return $usuario;
        });

        // Ya confirmada la transacción: el módulo de autenticación escucha este evento
        // para revocar las sesiones y los tokens vigentes del usuario.
        ContrasenaRestablecida::dispatch($usuario->id);

        return $usuario;
    }

    /**
     * Emite un token de un solo uso y devuelve su valor en claro (en BD solo se guarda el hash).
     * Lo usan los jobs de correo al momento de enviar.
     */
    public function generarToken(Usuario $usuario, string $tipo, $expiraEn): string
    {
        // Invalida tokens previos sin usar del mismo tipo para ese usuario
        TokenCuenta::where('usuario_id', $usuario->id)
            ->where('tipo', $tipo)
            ->whereNull('usado_en')
            ->update(['usado_en' => now()]);

        $tokenPlano = Str::random(64);

        TokenCuenta::create([
            'usuario_id' => $usuario->id,
            'tipo' => $tipo,
            'token_hash' => hash('sha256', $tokenPlano),
            'expira_en' => $expiraEn,
        ]);

        return $tokenPlano;
    }

    private function asegurarVigencia(?TokenCuenta $registro): void
    {
        if (! $registro) {
            throw new HttpException(400, 'ERR_TOKEN_INVALIDO');
        }
        if ($registro->usado_en !== null) {
            throw new HttpException(409, 'ERR_TOKEN_USADO');
        }
        if ($registro->expira_en->isPast()) {
            throw new HttpException(410, 'ERR_TOKEN_EXPIRADO');
        }
    }
}
