<?php

namespace App\Http\Requests\Integraciones;

use App\Http\Requests\SolicitudApi;
use App\Services\IntegracionRegistroService;
use App\Support\ReglasUsuario;
use Illuminate\Support\Arr;

/**
 * INT-01. En POST /registro/usuarios Registro indica `tipo`; POST /registro/estudiantes (la ruta original)
 * siempre crea estudiantes y no lo admite.
 */
class AltaUsuarioRegistroRequest extends SolicitudApi
{
    public function rules(): array
    {
        $tipoFijo = $this->route('tipo') !== null;

        return [
            ...Arr::except(ReglasUsuario::alta(), ['roles', 'roles.*']),
            'tipo' => $tipoFijo
                ? ['prohibited']
                : ['required', 'string', 'in:'.implode(',', IntegracionRegistroService::TIPOS)],
            // Registro elige el tipo, no los roles: los demás roles los asigna un administrador del IdP.
            'roles' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            ...ReglasUsuario::mensajes(),
            'tipo.required' => 'Indica el tipo: ESTUDIANTE o DOCENTE.',
            'tipo.in' => 'El tipo debe ser ESTUDIANTE o DOCENTE.',
            'tipo.prohibited' => 'Esta ruta solo crea estudiantes; para docentes usa POST /integraciones/registro/usuarios.',
            'roles.prohibited' => 'Registro Académico no asigna roles: indica el tipo (ESTUDIANTE o DOCENTE).',
        ];
    }

    /** ESTUDIANTE o DOCENTE (en mayúsculas). */
    public function tipo(): string
    {
        return strtoupper((string) ($this->route('tipo') ?? $this->validated('tipo')));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($tipo = $this->input('tipo'))) {
            $this->merge(['tipo' => strtoupper(trim($tipo))]);
        }
    }
}
