<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;
use App\Repositories\UsuarioRepository;

class ListarUsuariosRequest extends SolicitudApi
{
    protected string $mensajeValidacion = 'Los filtros enviados no son válidos.';

    public function rules(): array
    {
        return [
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:PENDIENTE,ACTIVO,INACTIVO'],
            'rol' => ['nullable', 'string', 'max:40'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.UsuarioRepository::POR_PAGINA_MAXIMO],
        ];
    }
}
