<?php

namespace App\Support;

/**
 * Reglas de validación de los datos de un usuario, compartidas por el alta individual (API)
 * y por cada fila de la carga masiva CSV.
 */
final class ReglasUsuario
{
    public static function alta(): array
    {
        return [
            'codigo' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            // Sin saltos de línea ni caracteres de control: en el CSV delatan una comilla sin cerrar que junta dos filas.
            'nombres' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'apellidos' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'correo' => ['required', 'string', 'email:rfc', 'max:180'],
            'unidad_id' => ['nullable', 'uuid'],
            ...self::roles(),
        ];
    }

    public static function roles(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1', 'max:10'],
            'roles.*' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
        ];
    }

    public static function mensajes(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max' => 'El campo :attribute no puede superar :max caracteres.',
            'email' => 'El correo no tiene un formato válido.',
            'uuid' => 'La unidad debe ser un identificador UUID válido.',
            'not_regex' => 'El campo :attribute no puede contener saltos de línea ni caracteres de control (revisa que no haya comillas sin cerrar).',
            'codigo.regex' => 'El código solo admite letras, números, punto, guion y guion bajo, y debe empezar con letra o número.',
            'roles.min' => 'Indica al menos un rol.',
            'roles.max' => 'Se admiten como máximo :max roles.',
            'roles.*.distinct' => 'Hay roles repetidos.',
        ];
    }
}
