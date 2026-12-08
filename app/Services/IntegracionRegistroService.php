<?php

namespace App\Services;

use App\Exceptions\GestionUsuarioException;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Support\ActorBitacora;

/**
 * INT-01: Registro Académico da de alta estudiantes al inscribirlos.
 *
 * La operación es idempotente: si Registro reenvía la misma alta (mismo código y correo), por ejemplo
 * tras un corte de red, se devuelve la cuenta existente sin crear otra ni reenviar el correo.
 */
class IntegracionRegistroService
{
    public const ROL = 'ESTUDIANTE';

    public function __construct(
        private readonly UsuarioService $usuarios,
        private readonly UsuarioRepository $repositorio,
    ) {}

    /**
     * @param  array{codigo: string, nombres: string, apellidos: string, correo: string, unidad_id?: ?string}  $datos
     * @return array{0: Usuario, 1: bool} La cuenta y si se creó en esta llamada.
     */
    public function altaEstudiante(array $datos, ActorBitacora $actor): array
    {
        if ($existente = $this->mismaCuenta($datos)) {
            return [$existente, false];
        }

        try {
            return [$this->usuarios->darDeAlta($datos, [self::ROL], $actor, 'REGISTRO'), true];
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
