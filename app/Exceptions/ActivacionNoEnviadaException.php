<?php

namespace App\Exceptions;

use App\Models\Usuario;
use RuntimeException;
use Throwable;

/**
 * CU-04: la cuenta SÍ se creó (PENDIENTE), pero el correo de activación no salió (p. ej. el servidor SMTP
 * rechazó la conexión con QUEUE_CONNECTION=sync). Quien llama responde con éxito y un aviso; el enlace se
 * puede reenviar después con UsuarioService::reenviarActivacion().
 */
class ActivacionNoEnviadaException extends RuntimeException
{
    public const AVISO = 'El usuario se creó en estado PENDIENTE, pero no se pudo enviar el correo de activación. Revisa la configuración de correo y usa "Reenviar activación".';

    public function __construct(public readonly Usuario $usuario, ?Throwable $causa = null)
    {
        parent::__construct(self::AVISO, 0, $causa);
    }
}
