<?php

namespace App\Http\Resources;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Esquema UsuarioResumen del contrato (docs/openapi.yaml). Se responde sin envoltura `data`.
 *
 * @mixin Usuario
 */
class UsuarioResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'correo' => $this->correo,
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'estado' => $this->estado,
            'roles' => $this->codigosRoles(),
            'unidad_id' => $this->unidad_id,
            'origen' => $this->origen,
            'creado_en' => $this->created_at?->toIso8601String(),
            'activado_en' => $this->activado_en?->toIso8601String(),
            'dado_baja_en' => $this->dado_baja_en?->toIso8601String(),
            'motivo_baja' => $this->motivo_baja,
        ];
    }
}
