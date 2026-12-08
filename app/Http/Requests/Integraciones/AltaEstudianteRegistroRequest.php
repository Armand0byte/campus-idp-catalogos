<?php

namespace App\Http\Requests\Integraciones;

use App\Http\Requests\SolicitudApi;
use App\Support\ReglasUsuario;
use Illuminate\Support\Arr;

class AltaEstudianteRegistroRequest extends SolicitudApi
{
    public function rules(): array
    {
        return [
            ...Arr::except(ReglasUsuario::alta(), ['roles', 'roles.*']),
            // Registro solo crea estudiantes: no elige roles.
            'roles' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            ...ReglasUsuario::mensajes(),
            'roles.prohibited' => 'Registro Académico no asigna roles: toda cuenta que crea es ESTUDIANTE.',
        ];
    }
}
