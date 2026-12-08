<?php

namespace App\Services;

use App\Events\RolesUsuarioActualizados;
use App\Events\UsuarioDadoDeBaja;
use App\Exceptions\GestionUsuarioException;
use App\Models\Usuario;
use App\Repositories\BitacoraRepository;
use App\Repositories\UsuarioRepository;
use App\Support\ActorBitacora;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gestión de usuarios: CU-04 (alta), CU-06 (baja) y CU-07 (roles). Cada operación se registra en la bitácora.
 */
class UsuarioService
{
    /**
     * Si PostgreSQL aborta una transacción por deadlock, Laravel la reintenta; en el reintento
     * se aplican las reglas sobre el estado ya confirmado (p. ej. ERR_ULTIMO_ADMIN).
     */
    private const INTENTOS = 3;

    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly BitacoraRepository $bitacora,
        private readonly NotificacionCuentaService $notificaciones,
        private readonly UnidadesAcademicasService $unidades,
    ) {}

    public function listar(array $filtros): LengthAwarePaginator
    {
        return $this->usuarios->paginar($filtros);
    }

    public function obtener(string $id): Usuario
    {
        return $this->usuarios->buscarPorId($id) ?? throw GestionUsuarioException::noEncontrado();
    }

    /**
     * CU-04: crea el usuario en PENDIENTE y programa su correo de activación (módulo de cuenta).
     * La usan el alta individual, cada fila de la carga CSV y la integración con Registro (INT-01).
     *
     * @param  array{codigo: string, nombres: string, apellidos: string, correo: string, unidad_id?: ?string}  $datos
     * @param  list<string>  $roles
     * @param  'MANUAL'|'CSV'|'REGISTRO'  $origen
     */
    public function darDeAlta(array $datos, array $roles, ActorBitacora $actor, string $origen = 'MANUAL'): Usuario
    {
        $roles = $this->validarRoles($roles);
        // INT-04, antes de abrir la transacción: puede hacer una llamada HTTP a Catálogos.
        $this->unidades->asegurarUnidadActiva($datos['unidad_id'] ?? null);

        try {
            return DB::transaction(function () use ($datos, $roles, $actor, $origen) {
                if ($this->usuarios->existeCorreo($datos['correo'])) {
                    throw GestionUsuarioException::correoDuplicado();
                }
                if ($this->usuarios->existeCodigo($datos['codigo'])) {
                    throw GestionUsuarioException::codigoDuplicado();
                }

                $usuario = $this->usuarios->crear([...$datos, 'origen' => $origen], $roles, $actor->usuarioId());

                // El job se encola al confirmar la transacción (afterCommit en NotificacionCuentaService).
                $this->notificaciones->programarActivacion($usuario->id, $usuario->correo, $usuario->nombres);

                $this->bitacora->registrar($actor, 'USUARIO_CREADO', 'usuario', $usuario->id, [
                    'codigo' => $usuario->codigo,
                    'correo' => $usuario->correo,
                    'roles' => $usuario->codigosRoles(),
                    'unidad_id' => $usuario->unidad_id,
                    'origen' => $origen,
                ]);

                return $usuario;
            });
        } catch (UniqueConstraintViolationException) {
            // Otra solicitud creó el mismo correo o código entre la comprobación y el INSERT.
            throw $this->usuarios->existeCorreo($datos['correo'])
                ? GestionUsuarioException::correoDuplicado()
                : GestionUsuarioException::codigoDuplicado();
        }
    }

    /**
     * CU-06: pasa el usuario a INACTIVO, anula sus enlaces pendientes y avisa para revocar sus sesiones.
     */
    public function darDeBaja(string $id, ?string $motivo, ActorBitacora $actor): Usuario
    {
        if (! Str::isUuid($id)) {
            throw GestionUsuarioException::noEncontrado();
        }

        $usuario = DB::transaction(function () use ($id, $motivo, $actor) {
            // Orden de bloqueo: rol ADMIN → tokens → usuario (ver UsuarioRepository).
            $this->usuarios->bloquearGestionAdministradores();
            $this->usuarios->invalidarTokensPendientes($id);
            $usuario = $this->usuarios->buscarPorId($id, bloquear: true) ?? throw GestionUsuarioException::noEncontrado();

            if ($actor->usuarioId() === $usuario->id) {
                throw GestionUsuarioException::autoBaja();
            }
            if ($usuario->estado === 'INACTIVO') {
                throw GestionUsuarioException::yaInactivo();
            }
            if ($usuario->estado === 'ACTIVO' && $usuario->tieneRol('ADMIN')) {
                $this->asegurarOtroAdministrador($usuario);
            }

            $estadoAnterior = $usuario->estado;
            $this->usuarios->darDeBaja($usuario, $motivo, $actor->usuarioId());

            $this->bitacora->registrar($actor, 'USUARIO_BAJA', 'usuario', $usuario->id, [
                'estado_anterior' => $estadoAnterior,
                'motivo' => $usuario->motivo_baja,
            ]);

            return $usuario;
        }, self::INTENTOS);

        // Ya confirmada la transacción, igual que ContrasenaRestablecida en el módulo de cuenta.
        UsuarioDadoDeBaja::dispatch($usuario->id, $usuario->motivo_baja);

        return $usuario;
    }

    /**
     * CU-07: reemplaza los roles del usuario por `$roles`.
     *
     * @param  list<string>  $roles
     */
    public function actualizarRoles(string $id, array $roles, ActorBitacora $actor): Usuario
    {
        $roles = $this->validarRoles($roles);

        [$usuario, $cambios] = DB::transaction(function () use ($id, $roles, $actor) {
            $this->usuarios->bloquearGestionAdministradores();
            $usuario = $this->usuarios->buscarPorId($id, bloquear: true) ?? throw GestionUsuarioException::noEncontrado();

            $pierdeAdmin = $usuario->tieneRol('ADMIN') && ! in_array('ADMIN', $roles, true);

            if ($pierdeAdmin && $actor->usuarioId() === $usuario->id) {
                throw GestionUsuarioException::autoQuitarAdmin();
            }
            if ($pierdeAdmin && $usuario->estado === 'ACTIVO') {
                $this->asegurarOtroAdministrador($usuario);
            }

            $antes = $usuario->codigosRoles();
            $cambios = $this->usuarios->sincronizarRoles($usuario, $roles, $actor->usuarioId());

            if ($cambios['agregados'] !== [] || $cambios['quitados'] !== []) {
                $this->bitacora->registrar($actor, 'ROLES_ACTUALIZADOS', 'usuario', $usuario->id, [
                    'antes' => $antes,
                    'despues' => $usuario->codigosRoles(),
                    ...$cambios,
                ]);
            }

            return [$usuario, $cambios];
        }, self::INTENTOS);

        if ($cambios['agregados'] !== [] || $cambios['quitados'] !== []) {
            RolesUsuarioActualizados::dispatch($usuario->id, $usuario->codigosRoles());
        }

        return $usuario;
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function validarRoles(array $roles): array
    {
        $roles = UsuarioRepository::normalizarRoles($roles);

        if ($roles === [] || in_array('', $roles, true)) {
            throw GestionUsuarioException::sinRoles();
        }

        $inexistentes = $this->usuarios->rolesInexistentes($roles);
        if ($inexistentes !== []) {
            throw GestionUsuarioException::rolesInexistentes($inexistentes);
        }

        return $roles;
    }

    private function asegurarOtroAdministrador(Usuario $usuario): void
    {
        $otros = array_diff($this->usuarios->idsAdministradoresActivos(), [$usuario->id]);

        if ($otros === []) {
            throw GestionUsuarioException::ultimoAdmin();
        }
    }
}
