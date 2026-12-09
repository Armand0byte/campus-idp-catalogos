<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Regla de negocio incumplida en la gestión de usuarios. Laravel llama a render() y responde
 * con el formato de error del contrato: { error_code, mensaje, detalle }.
 */
class GestionUsuarioException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $mensaje,
        public readonly array $detalle = [],
    ) {
        parent::__construct($mensaje);
    }

    public static function noEncontrado(): self
    {
        return new self(404, 'ERR_USUARIO_NO_ENCONTRADO', 'El usuario solicitado no existe.');
    }

    public static function correoDuplicado(): self
    {
        return new self(409, 'ERR_CORREO_DUPLICADO', 'Ya existe una cuenta registrada con ese correo.', [
            'correo' => ['El correo ya está en uso.'],
        ]);
    }

    public static function codigoDuplicado(): self
    {
        return new self(409, 'ERR_CODIGO_DUPLICADO', 'Ya existe una cuenta registrada con ese código.', [
            'codigo' => ['El código ya está en uso.'],
        ]);
    }

    /**
     * @param  list<string>  $roles
     */
    public static function rolesInexistentes(array $roles): self
    {
        return new self(422, 'ERR_ROL_INEXISTENTE', 'Uno o más roles no existen.', [
            'roles' => ['Roles no reconocidos: '.implode(', ', $roles).'.'],
        ]);
    }

    public static function sinRoles(): self
    {
        return new self(422, 'ERR_VALIDACION', 'El usuario debe tener al menos un rol.', [
            'roles' => ['Selecciona al menos un rol.'],
        ]);
    }

    public static function unidadInexistente(): self
    {
        return new self(422, 'ERR_UNIDAD_INEXISTENTE', 'La unidad académica no existe o no está activa en Catálogos.', [
            'unidad_id' => ['Selecciona una facultad activa del catálogo.'],
        ]);
    }

    public static function catalogosNoDisponibles(): self
    {
        return new self(503, 'ERR_CATALOGOS_NO_DISPONIBLE', 'No se pudo validar la unidad académica porque Catálogos no responde. Intenta más tarde o registra al usuario sin unidad.');
    }

    public static function noPendiente(): self
    {
        return new self(409, 'ERR_USUARIO_NO_PENDIENTE', 'Solo se puede reenviar la activación a cuentas en estado PENDIENTE.');
    }

    public static function correoNoEnviado(): self
    {
        return new self(503, 'ERR_CORREO_NO_ENVIADO', 'No se pudo enviar el correo de activación. Revisa la configuración de correo del servidor e intenta de nuevo.');
    }

    public static function yaInactivo(): self
    {
        return new self(409, 'ERR_USUARIO_INACTIVO', 'El usuario ya se encuentra dado de baja.');
    }

    public static function autoBaja(): self
    {
        return new self(409, 'ERR_AUTO_BAJA', 'No puedes darte de baja a ti mismo.');
    }

    public static function autoQuitarAdmin(): self
    {
        return new self(409, 'ERR_AUTO_QUITAR_ADMIN', 'No puedes quitarte tu propio rol de administrador.');
    }

    public static function ultimoAdmin(): self
    {
        return new self(409, 'ERR_ULTIMO_ADMIN', 'Debe quedar al menos un administrador activo en el sistema.');
    }

    // ---------- Carga masiva CSV: el archivo completo se rechaza sin crear a nadie ----------

    public static function csvEstructura(string $mensaje, array $detalle = []): self
    {
        return new self(400, 'ERR_CSV_ESTRUCTURA', $mensaje, $detalle);
    }

    /**
     * @param  list<int>  $filas
     */
    public static function csvInyeccion(array $filas): self
    {
        return new self(400, 'ERR_CSV_INYECCION', 'El archivo contiene celdas que empiezan con =, +, -, @ o caracteres de control. Corrígelas y vuelve a cargarlo.', [
            'filas' => $filas,
        ]);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'error_code' => $this->errorCode,
            'mensaje' => $this->getMessage(),
            'detalle' => $this->detalle,
        ], $this->status);
    }
}
