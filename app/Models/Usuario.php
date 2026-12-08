<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
        'estado',
        'activado_en',
        'unidad_id',
        'origen',
        'dado_baja_en',
        'dado_baja_por',
        'motivo_baja',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'activado_en' => 'datetime',
        'dado_baja_en' => 'datetime',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'usuario_rol', 'usuario_id', 'rol_codigo')
            ->withPivot('asignado_por', 'asignado_en');
    }

    /**
     * @return list<string>
     */
    public function codigosRoles(): array
    {
        return $this->roles->pluck('codigo')->sort()->values()->all();
    }

    public function tieneRol(string $codigo): bool
    {
        return $this->roles->contains('codigo', strtoupper($codigo));
    }
}
