<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Quién ejecuta una operación de gestión: un usuario autenticado, un sistema integrado (INT-01)
 * o el propio sistema (comandos de consola, jobs).
 */
final class ActorBitacora
{
    private function __construct(
        public readonly string $tipo,
        public readonly ?string $id,
        public readonly ?string $ip = null,
        public readonly ?string $userAgent = null,
    ) {}

    public static function usuario(string $usuarioId, ?Request $request = null): self
    {
        return new self('USUARIO', $usuarioId, $request?->ip(), self::recortar($request?->userAgent()));
    }

    public static function integracion(string $nombre, ?Request $request = null): self
    {
        return new self('INTEGRACION', strtoupper($nombre), $request?->ip(), self::recortar($request?->userAgent()));
    }

    public static function sistema(): self
    {
        return new self('SISTEMA', null);
    }

    /**
     * UUID del usuario que actúa, para columnas como `asignado_por` o `dado_baja_por`.
     */
    public function usuarioId(): ?string
    {
        return $this->tipo === 'USUARIO' ? $this->id : null;
    }

    private static function recortar(?string $valor): ?string
    {
        return $valor === null ? null : mb_substr($valor, 0, 255);
    }
}
