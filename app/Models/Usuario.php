<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    use HasUuids;

    protected $table = 'usuarios';

    protected $fillable = [
        'codigo',
        'nombres',
        'apellidos',
        'correo',
        'password',
        'rol',
        'estado',
        'activado_en',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'activado_en' => 'datetime',
    ];
}
