<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;

class BajaUsuarioRequest extends SolicitudApi
{
    public function rules(): array
    {
        return [
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }
}
