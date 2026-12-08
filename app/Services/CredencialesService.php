<?php

namespace App\Services;

use App\Exceptions\AuthException;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CredencialesService
{
    /**
     * Verifica correo + clave. Mensaje genérico para no revelar si el correo existe;
     * el estado de la cuenta solo se informa DESPUÉS de acertar la clave.
     * Ambos casos responden 401, como pide docs/openapi.yaml (/auth/login).
     */
    public function verificar(string $correo, string $clave): Usuario
    {
        $usuario = Usuario::whereRaw('LOWER(correo) = ?', [strtolower(trim($correo))])->first();

        // Se calcula siempre un hash para igualar tiempos de respuesta.
        $hash = $usuario?->password ?: Hash::make(Str::random(16));
        $ok = Hash::check($clave, $hash) && $usuario !== null;

        if (! $ok) {
            throw new AuthException('ERR_CREDENCIALES_INVALIDAS', 'Correo o contraseña incorrectos.', 401);
        }
        if ($usuario->estado !== 'ACTIVO') {
            $msg = $usuario->estado === 'PENDIENTE'
                ? 'Tu cuenta aún no está activada. Revisa tu correo.'
                : 'Tu cuenta está inactiva. Contacta a soporte.';
            throw new AuthException('ERR_CUENTA_NO_ACTIVA', $msg, 401);
        }
        return $usuario;
    }
}
