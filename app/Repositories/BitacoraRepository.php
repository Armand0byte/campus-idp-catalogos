<?php

namespace App\Repositories;

use App\Models\Bitacora;
use App\Support\ActorBitacora;

class BitacoraRepository
{
    /**
     * Claves que nunca se guardan en la bitácora, aunque lleguen en los datos.
     */
    private const CLAVES_SENSIBLES = ['password', 'password_nueva', 'password_confirmacion', 'token', 'token_hash', 'api_key'];

    public function registrar(
        ActorBitacora $actor,
        string $accion,
        string $entidad,
        ?string $entidadId = null,
        array $datos = [],
    ): Bitacora {
        return Bitacora::create([
            'actor_tipo' => $actor->tipo,
            'actor_id' => $actor->id,
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'datos' => $datos === [] ? null : $this->depurar($datos),
            'ip' => $actor->ip,
            'user_agent' => $actor->userAgent,
            'creado_en' => now(),
        ]);
    }

    private function depurar(array $datos): array
    {
        $limpios = [];

        foreach ($datos as $clave => $valor) {
            if (is_string($clave) && in_array(strtolower($clave), self::CLAVES_SENSIBLES, true)) {
                continue;
            }

            $limpios[$clave] = is_array($valor) ? $this->depurar($valor) : $valor;
        }

        return $limpios;
    }
}
