<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;
use App\Support\ReglasUsuario;

class AltaUsuarioRequest extends SolicitudApi
{
    public function rules(): array
    {
        return ReglasUsuario::alta();
    }

    public function messages(): array
    {
        return ReglasUsuario::mensajes();
    }
}
