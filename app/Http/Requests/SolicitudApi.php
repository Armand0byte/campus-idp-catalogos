<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base de las solicitudes de la API: los errores de validación salen con el formato del contrato.
 * La autorización por rol la hace el middleware de la ruta.
 */
abstract class SolicitudApi extends FormRequest
{
    protected string $mensajeValidacion = 'Los datos enviados no son válidos.';

    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'error_code' => 'ERR_VALIDACION',
            'mensaje' => $this->mensajeValidacion,
            'detalle' => $validator->errors()->toArray(),
        ], 422));
    }
}
