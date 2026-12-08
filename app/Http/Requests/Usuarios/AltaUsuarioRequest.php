<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;

class AltaUsuarioRequest extends SolicitudApi
{
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'nombres' => ['required', 'string', 'max:120'],
            'apellidos' => ['required', 'string', 'max:120'],
            'correo' => ['required', 'string', 'email:rfc', 'max:180'],
            'unidad_id' => ['nullable', 'uuid'],
            'roles' => ['required', 'array', 'min:1', 'max:10'],
            'roles.*' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
        ];
    }
}
