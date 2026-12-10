<?php

namespace App\Services;

use App\Exceptions\GestionUsuarioException;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Support\ActorBitacora;

/**
 * INT-01: Registro Académico da de alta a estudiantes y docentes. Cada tipo recibe ese único rol;
 * los demás roles los asigna un administrador del IdP.
 *
 * La operación es idempotente: si Registro reenvía la misma alta (mismo código y correo), por ejemplo
 * tras un corte de red, se devuelve la cuenta existente sin crear otra ni reenviar el correo.
 */
class IntegracionRegistroService
{
    /** Tipos que puede crear Registro; cada uno es también el rol que recibe la cuenta. */
    public const TIPOS = ['ESTUDIANTE', 'DOCENTE'];

    public function __construct(
        private readonly UsuarioService $usuarios,
        private readonly UsuarioRepository $repositorio,
    ) {}

    /**
     * @param  array{codigo: string, nombres: string, apellidos: string, correo: string, unidad_id?: ?string}  $datos
     * @param  'ESTUDIANTE'|'DOCENTE'  $tipo
     * @return array{0: Usuario, 1: bool} La cuenta y si se creó en esta llamada.
     */
    public function alta(array $datos, string $tipo, ActorBitacora $actor): array
    {
        if (! in_array($tipo, self::TIPOS, true)) {
            throw new \InvalidArgumentException("Registro no puede crear cuentas de tipo {$tipo}.");
        }

        if ($existente = $this->mismaCuenta($datos)) {
            return [$existente, false];
        }

        try {
            return [$this->usuarios->darDeAlta($datos, [$tipo], $actor, 'REGISTRO'), true];
        } catch (GestionUsuarioException $e) {
            // Dos reenvíos simultáneos: el segundo choca con el primero, que ya creó la misma cuenta.
            if (in_array($e->errorCode, ['ERR_CORREO_DUPLICADO', 'ERR_CODIGO_DUPLICADO'], true)
                && $existente = $this->mismaCuenta($datos)) {
                return [$existente, false];
            }

            throw $e;
        }
    }

    /**
     * La cuenta que Registro ya creó con el mismo código y correo, si existe. Cualquier otra coincidencia
     * (solo uno de los dos datos, o una cuenta creada por un administrador, p. ej. un DOCENTE o ADMIN)
     * no es "la misma alta": darDeAlta() responderá 409 sin devolver datos de esa cuenta.
     */
    private function mismaCuenta(array $datos): ?Usuario
    {
        $usuario = $this->repositorio->buscarPorCodigo($datos['codigo']);

        return $usuario
            && $usuario->origen === 'REGISTRO'
            && $usuario->correo === UsuarioRepository::normalizarCorreo($datos['correo'])
            ? $usuario
            : null;
    }
}
