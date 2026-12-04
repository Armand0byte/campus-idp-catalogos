<?php

namespace App\Services;

use App\Mail\ActivarCuentaMail;
use App\Mail\RecuperarClaveMail;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CuentaCicloVidaService
{
    public function emitirActivacion(Usuario $usuario, int $horas = 24): void
    {
        $tokenPlano = $this->generarToken($usuario, 'ACTIVACION', now()->addHours($horas));
        Mail::to($usuario->correo)->queue(new ActivarCuentaMail($usuario, $tokenPlano, $horas));
    }

    public function solicitarRecuperacion(string $correo, int $minutos = 30): void
    {
        $usuario = Usuario::whereRaw('LOWER(correo) = ?', [strtolower(trim($correo))])->first();

        // Anti-enumeración: si no existe o no está ACTIVO, retornamos en silencio
        if (! $usuario || $usuario->estado !== 'ACTIVO') {
            return;
        }

        $tokenPlano = $this->generarToken($usuario, 'RECUPERACION', now()->addMinutes($minutos));
        Mail::to($usuario->correo)->queue(new RecuperarClaveMail($usuario, $tokenPlano, $minutos));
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
        return DB::transaction(function () use ($tokenPlano, $nuevaClave) {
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
    }

    private function generarToken(Usuario $usuario, string $tipo, $expiraEn): string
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
