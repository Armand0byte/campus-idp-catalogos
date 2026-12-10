<?php

namespace App\Http\Resources;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Respuesta de INT-01 para Registro Académico: solo lo que necesita para enlazar a la persona con su cuenta.
 * No incluye la lista de roles, datos de baja ni campos de auditoría.
 *
 * @mixin Usuario
 */
class UsuarioRegistroResource extends JsonResource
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
            'tipo' => $this->tieneRol('DOCENTE') ? 'DOCENTE' : 'ESTUDIANTE',
            'unidad_id' => $this->unidad_id,
            'estado' => $this->estado,
            'creado_en' => $this->created_at?->toIso8601String(),
        ];
    }
}
