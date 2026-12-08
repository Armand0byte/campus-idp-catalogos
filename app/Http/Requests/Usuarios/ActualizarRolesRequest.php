<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;

class ActualizarRolesRequest extends SolicitudApi
{
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1', 'max:10'],
            'roles.*' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
        ];
    }
}
