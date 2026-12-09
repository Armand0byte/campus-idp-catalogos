<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rol extends Model
{
    /** Administra el IdP. Siempre debe quedar al menos uno activo. */
    public const ADMIN = 'ADMIN';

    /** Ámbito de los roles que comparten todas las aplicaciones; los demás llevan el código del grupo (G02, G04...). */
    public const AMBITO_INSTITUCIONAL = 'INSTITUCIONAL';

    protected $table = 'roles';

    protected $primaryKey = 'codigo';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['codigo', 'nombre', 'ambito', 'prioridad', 'descripcion'];

    /** Menor número = más privilegio: define el rol principal de un usuario con varios roles. */
    protected $casts = ['prioridad' => 'integer'];

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'usuario_rol', 'rol_codigo', 'usuario_id');
    }
}
