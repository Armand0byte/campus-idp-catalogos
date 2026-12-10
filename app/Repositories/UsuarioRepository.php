<?php

namespace App\Repositories;

use App\Models\Rol;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class UsuarioRepository
{
    public const POR_PAGINA_MAXIMO = 100;

    public function buscarPorId(string $id, bool $bloquear = false): ?Usuario
    {
        // En PostgreSQL un id que no es UUID provoca un error de SQL en lugar de "no encontrado".
        if (! Str::isUuid($id)) {
            return null;
        }

        $query = Usuario::with('roles')->whereKey($id);

        if ($bloquear) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function buscarPorCodigo(string $codigo): ?Usuario
    {
        return Usuario::with('roles')->where('codigo', self::normalizarCodigo($codigo))->first();
    }

    public function existeCorreo(string $correo, ?string $excluirId = null): bool
    {
        return Usuario::whereRaw('LOWER(correo) = ?', [self::normalizarCorreo($correo)])
            ->when(Str::isUuid((string) $excluirId), fn (Builder $q) => $q->whereKeyNot($excluirId))
            ->exists();
    }

    public function existeCodigo(string $codigo, ?string $excluirId = null): bool
    {
        return Usuario::where('codigo', self::normalizarCodigo($codigo))
            ->when(Str::isUuid((string) $excluirId), fn (Builder $q) => $q->whereKeyNot($excluirId))
            ->exists();
    }

    /**
     * Devuelve los códigos de `$codigos` que no existen en el catálogo de roles.
     *
     * @param  list<string>  $codigos
     * @return list<string>
     */
    /**
     * Catálogo de roles: primero los institucionales y luego los de cada grupo, de mayor a menor privilegio.
     *
     * @return Collection<int, Rol>
     */
    public function catalogoRoles(): Collection
    {
        return Rol::query()
            ->orderByRaw('CASE WHEN ambito = ? THEN 0 ELSE 1 END', [Rol::AMBITO_INSTITUCIONAL])
            ->orderBy('ambito')
            ->orderBy('prioridad')
            ->orderBy('codigo')
            ->get();
    }

    public function rolesInexistentes(array $codigos): array
    {
        $codigos = self::normalizarRoles($codigos);
        $existentes = Rol::whereIn('codigo', $codigos)->pluck('codigo')->all();

        return array_values(array_diff($codigos, $existentes));
    }

    /**
     * Crea el usuario en PENDIENTE con sus roles. Se espera dentro de una transacción del servicio.
     *
     * @param  array{codigo: string, nombres: string, apellidos: string, correo: string, unidad_id?: ?string, origen?: string}  $datos
     * @param  list<string>  $roles
     */
    public function crear(array $datos, array $roles, ?string $asignadoPor = null): Usuario
    {
        $usuario = Usuario::create([
            'codigo' => self::normalizarCodigo($datos['codigo']),
            'nombres' => trim($datos['nombres']),
            'apellidos' => trim($datos['apellidos']),
            'correo' => self::normalizarCorreo($datos['correo']),
            'unidad_id' => isset($datos['unidad_id']) ? strtolower($datos['unidad_id']) : null, // PostgreSQL devuelve los UUID en minúsculas
            'origen' => $datos['origen'] ?? 'MANUAL',
            'estado' => 'PENDIENTE',
        ]);

        $usuario->roles()->attach($this->filasPivote(self::normalizarRoles($roles), $asignadoPor));

        return $usuario->load('roles');
    }

    /**
     * Deja al usuario exactamente con `$roles`. Los roles que ya tenía conservan su fecha y autor de asignación.
     *
     * @param  list<string>  $roles
     * @return array{agregados: list<string>, quitados: list<string>}
     */
    public function sincronizarRoles(Usuario $usuario, array $roles, ?string $asignadoPor = null): array
    {
        $nuevos = self::normalizarRoles($roles);
        $actuales = $usuario->roles()->pluck('codigo')->all();

        $agregados = array_values(array_diff($nuevos, $actuales));
        $quitados = array_values(array_diff($actuales, $nuevos));

        if ($quitados !== []) {
            $usuario->roles()->detach($quitados);
        }
        if ($agregados !== []) {
            $usuario->roles()->attach($this->filasPivote($agregados, $asignadoPor));
        }

        $usuario->load('roles');

        return ['agregados' => $agregados, 'quitados' => $quitados];
    }

    public function darDeBaja(Usuario $usuario, ?string $motivo, ?string $dadoBajaPor): Usuario
    {
        $usuario->update([
            'estado' => 'INACTIVO',
            'dado_baja_en' => now(),
            'dado_baja_por' => $dadoBajaPor,
            'motivo_baja' => $motivo === null ? null : mb_substr(trim($motivo), 0, 500),
        ]);

        return $usuario;
    }

    /**
     * Bloquea la fila ADMIN del catálogo de roles. Las operaciones que pueden dejar al sistema sin
     * administrador la toman primero, así se ejecutan una tras otra y siempre en el mismo orden de bloqueo
     * (rol ADMIN → tokens → usuario), sin deadlocks.
     */
    public function bloquearGestionAdministradores(): void
    {
        Rol::whereKey(Rol::ADMIN)->lockForUpdate()->first();
    }

    /**
     * @return list<string>
     */
    public function idsAdministradoresActivos(): array
    {
        return Usuario::where('estado', 'ACTIVO')
            ->whereHas('roles', fn (Builder $r) => $r->where('codigo', Rol::ADMIN))
            ->pluck('id')
            ->all();
    }

    /**
     * Anula los enlaces de activación y recuperación sin usar. Se llama antes de bloquear al usuario,
     * en el mismo orden que activarCuenta() (token → usuario), para no provocar deadlocks.
     */
    public function invalidarTokensPendientes(string $usuarioId): int
    {
        return TokenCuenta::where('usuario_id', $usuarioId)
            ->whereNull('usado_en')
            ->update(['usado_en' => now()]);
    }

    /**
     * @param  array{buscar?: ?string, estado?: ?string, rol?: ?string, page?: int, per_page?: int}  $filtros
     */
    public function paginar(array $filtros): LengthAwarePaginator
    {
        $porPagina = min(max((int) ($filtros['per_page'] ?? 10), 1), self::POR_PAGINA_MAXIMO);
        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        return Usuario::with('roles')
            ->when($buscar !== '', function (Builder $q) use ($buscar) {
                $patron = '%'.addcslashes(mb_strtolower($buscar), '\\%_').'%';

                $q->where(function (Builder $q) use ($patron) {
                    foreach (['nombres', 'apellidos', 'correo', 'codigo'] as $columna) {
                        $q->orWhereRaw("LOWER({$columna}) LIKE ? ESCAPE '\\'", [$patron]);
                    }
                });
            })
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['rol'] ?? null, fn (Builder $q, string $rol) => $q->whereHas(
                'roles',
                fn (Builder $r) => $r->where('codigo', strtoupper($rol))
            ))
            ->when($filtros['ids'] ?? null, fn (Builder $q, array $ids) => $q->whereIn('id', array_map('strtolower', $ids)))
            ->when(
                ($filtros['orden'] ?? null) === 'nombre',
                fn (Builder $q) => $q->orderBy('apellidos')->orderBy('nombres'),
                fn (Builder $q) => $q->orderByDesc('created_at'),
            )
            ->orderBy('id')
            ->paginate($porPagina, ['*'], 'page', max((int) ($filtros['page'] ?? 1), 1));
    }

    public static function normalizarCorreo(string $correo): string
    {
        return mb_strtolower(trim($correo));
    }

    public static function normalizarCodigo(string $codigo): string
    {
        return mb_strtoupper(trim($codigo));
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    public static function normalizarRoles(array $roles): array
    {
        return array_values(array_unique(array_map(fn ($r) => strtoupper(trim((string) $r)), $roles)));
    }

    private function filasPivote(array $roles, ?string $asignadoPor): array
    {
        $ahora = now();

        return collect($roles)
            ->mapWithKeys(fn (string $rol) => [$rol => ['asignado_por' => $asignadoPor, 'asignado_en' => $ahora]])
            ->all();
    }
}
