<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rol extends Model
{
    /** De mayor a menor privilegio. Define el rol principal de un usuario con varios roles. */
    public const JERARQUIA = ['ADMIN', 'SOPORTE', 'DOCENTE', 'ESTUDIANTE'];

    protected $table = 'roles';

    protected $primaryKey = 'codigo';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['codigo', 'nombre'];

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'usuario_rol', 'rol_codigo', 'usuario_id');
    }
}
