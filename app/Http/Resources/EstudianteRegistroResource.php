<?php

namespace App\Http\Resources;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Respuesta de INT-01 para Registro Académico: solo lo que necesita para enlazar al estudiante con su cuenta.
 * No incluye roles, datos de baja ni campos de auditoría.
 *
 * @mixin Usuario
 */
class EstudianteRegistroResource extends JsonResource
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
            'unidad_id' => $this->unidad_id,
            'estado' => $this->estado,
            'creado_en' => $this->created_at?->toIso8601String(),
        ];
    }
}
