<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de solo inserción: se escribe a través de BitacoraRepository y nunca se actualiza.
 */
class Bitacora extends Model
{
    protected $table = 'bitacora';

    public $timestamps = false;

    protected $fillable = [
        'actor_tipo',
        'actor_id',
        'accion',
        'entidad',
        'entidad_id',
        'datos',
        'ip',
        'user_agent',
        'creado_en',
    ];

    protected $casts = [
        'datos' => 'array',
        'creado_en' => 'datetime',
    ];
}
