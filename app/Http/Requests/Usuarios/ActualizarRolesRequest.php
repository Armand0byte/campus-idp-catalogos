<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;
use App\Support\ReglasUsuario;

class ActualizarRolesRequest extends SolicitudApi
{
    public function rules(): array
    {
        return ReglasUsuario::roles();
    }

    public function messages(): array
    {
        return ReglasUsuario::mensajes();
    }
}
