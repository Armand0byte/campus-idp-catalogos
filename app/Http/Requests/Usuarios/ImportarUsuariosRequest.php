<?php

namespace App\Http\Requests\Usuarios;

use App\Http\Requests\SolicitudApi;
use App\Services\ImportacionUsuariosService;

class ImportarUsuariosRequest extends SolicitudApi
{
    protected string $mensajeValidacion = 'Adjunta un archivo CSV válido.';

    public function rules(): array
    {
        return [
            'archivo' => [
                'required',
                'file',
                'max:'.ImportacionUsuariosService::TAMANO_MAXIMO_KB,
                'extensions:csv,txt',
                'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Adjunta el archivo CSV.',
            'archivo.max' => 'El archivo no puede superar :max KB.',
            'archivo.extensions' => 'El archivo debe tener extensión .csv.',
            'archivo.mimetypes' => 'El archivo debe ser de texto CSV.',
        ];
    }
}
