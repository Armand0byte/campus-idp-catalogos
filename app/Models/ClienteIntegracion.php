<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Sistema del campus (grupo) que consume la API del IdP con su llave X-API-Key.
 */
class ClienteIntegracion extends Model
{
    use HasUuids;

    /** Consultar el directorio de usuarios (GET /integraciones/usuarios). */
    public const PERMISO_DIRECTORIO = 'usuarios.leer';

    /** Dar de alta estudiantes y docentes (INT-01, solo Registro Académico). */
    public const PERMISO_ALTA = 'usuarios.alta';

    public const PERMISOS = [self::PERMISO_DIRECTORIO, self::PERMISO_ALTA];

    protected $table = 'clientes_integracion';

    protected $fillable = ['codigo', 'nombre', 'llave_sha256', 'permisos', 'activo', 'ultimo_uso_en'];

    protected $hidden = ['llave_sha256'];

    protected $casts = [
        'permisos' => 'array',
        'activo' => 'boolean',
        'ultimo_uso_en' => 'datetime',
    ];

    public static function hashLlave(string $llave): string
    {
        return hash('sha256', $llave);
    }

    /**
     * Llave nueva de 256 bits. El prefijo ayuda a reconocerla si aparece en un log o un repositorio.
     */
    public static function generarLlave(): string
    {
        return 'idp_'.bin2hex(random_bytes(32));
    }

    public function tienePermiso(string $permiso): bool
    {
        return in_array($permiso, $this->permisos ?? [], true);
    }
}
