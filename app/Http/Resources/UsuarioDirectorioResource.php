<?php

namespace App\Http\Resources;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lo que ven los otros sistemas del campus de un usuario: identidad y roles. Sin datos de auditoría,
 * de baja ni de origen, que son internos del IdP.
 *
 * @mixin Usuario
 */
class UsuarioDirectorioResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'correo' => $this->correo,
            'estado' => $this->estado,
            'rol' => $this->rolPrincipal(),
            'roles' => $this->codigosRoles(),
            'unidad_id' => $this->unidad_id,
        ];
    }
}
