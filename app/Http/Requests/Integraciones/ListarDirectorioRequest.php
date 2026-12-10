<?php

namespace App\Http\Requests\Integraciones;

use App\Http\Requests\SolicitudApi;
use App\Repositories\UsuarioRepository;

class ListarDirectorioRequest extends SolicitudApi
{
    public const IDS_MAXIMO = 100;

    /** `ids` llega como "id1,id2" en la URL; se convierte en lista para validar cada uno. */
    protected function prepareForValidation(): void
    {
        if (is_string($ids = $this->query('ids'))) {
            $this->merge(['ids' => array_values(array_filter(array_map('trim', explode(',', $ids))))]);
        }
    }

    public function rules(): array
    {
        return [
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:PENDIENTE,ACTIVO,INACTIVO'],
            'rol' => ['nullable', 'string', 'max:40'],
            'ids' => ['nullable', 'array', 'max:'.self::IDS_MAXIMO],
            'ids.*' => ['uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.UsuarioRepository::POR_PAGINA_MAXIMO],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.max' => 'Consulta como máximo '.self::IDS_MAXIMO.' ids por petición.',
            'ids.*.uuid' => 'Cada id debe ser el UUID que entregó el IdP.',
        ];
    }
}
