<?php

namespace App\Console\Commands;

use App\Exceptions\ActivacionNoEnviadaException;
use App\Exceptions\GestionUsuarioException;
use App\Models\Rol;
use App\Repositories\BitacoraRepository;
use App\Repositories\UsuarioRepository;
use App\Services\UsuarioService;
use App\Support\ActorBitacora;
use App\Support\ReglasUsuario;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea el primer administrador del IdP en un servidor recién instalado. Los demás usuarios se crean desde la PWA.
 */
class CrearAdministrador extends Command
{
    protected $signature = 'usuarios:crear-admin
        {--correo= : Correo del administrador}
        {--codigo= : Código o carnet institucional}
        {--nombres= : Nombres}
        {--apellidos= : Apellidos}
        {--activacion : En lugar de pedir la contraseña, envía el correo de activación}
        {--forzar : Crear otro administrador aunque ya exista uno activo}';

    protected $description = 'Crea el primer administrador del IdP (rol ADMIN)';

    public function handle(UsuarioRepository $usuarios, BitacoraRepository $bitacora, UsuarioService $servicio): int
    {
        if (! $this->option('forzar') && $usuarios->idsAdministradoresActivos() !== []) {
            $this->error('Ya existe un administrador activo. Crea los demás usuarios desde la PWA (o usa --forzar).');

            return self::FAILURE;
        }

        $datos = [
            'correo' => mb_strtolower(trim((string) ($this->option('correo') ?? $this->ask('Correo')))),
            'codigo' => trim((string) ($this->option('codigo') ?? $this->ask('Código o carnet'))),
            'nombres' => trim((string) ($this->option('nombres') ?? $this->ask('Nombres'))),
            'apellidos' => trim((string) ($this->option('apellidos') ?? $this->ask('Apellidos'))),
        ];

        $reglas = Arr::only(ReglasUsuario::alta(), array_keys($datos));
        if (! $this->validar($datos, $reglas, ReglasUsuario::mensajes())) {
            return self::FAILURE;
        }
        if ($usuarios->existeCorreo($datos['correo']) || $usuarios->existeCodigo($datos['codigo'])) {
            $this->error('Ya existe una cuenta con ese correo o código.');

            return self::FAILURE;
        }

        if ($this->option('activacion')) {
            return $this->conActivacion($servicio, $datos);
        }

        $password = (string) $this->secret('Contraseña (12+ caracteres, mayúscula, minúscula, número y símbolo)');
        $politica = ['password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()]];
        $entrada = ['password' => $password, 'password_confirmation' => (string) $this->secret('Repite la contraseña')];
        if (! $this->validar($entrada, $politica)) {
            return self::FAILURE;
        }

        $usuario = DB::transaction(function () use ($usuarios, $bitacora, $datos, $password) {
            $usuario = $usuarios->crear([...$datos, 'origen' => 'MANUAL'], [Rol::ADMIN]);
            $usuario->update(['password' => Hash::make($password), 'estado' => 'ACTIVO', 'activado_en' => now()]);

            $bitacora->registrar(ActorBitacora::sistema(), 'USUARIO_CREADO', 'usuario', $usuario->id, [
                'codigo' => $usuario->codigo,
                'correo' => $usuario->correo,
                'roles' => [Rol::ADMIN],
                'origen' => 'CONSOLA',
            ]);

            return $usuario;
        });

        $this->info("Administrador {$usuario->correo} creado y ACTIVO. Ya puede iniciar sesión en la PWA.");

        return self::SUCCESS;
    }

    private function conActivacion(UsuarioService $servicio, array $datos): int
    {
        try {
            $usuario = $servicio->darDeAlta($datos, [Rol::ADMIN], ActorBitacora::sistema());
        } catch (ActivacionNoEnviadaException $e) {
            $this->warn(ActivacionNoEnviadaException::AVISO);

            return self::FAILURE;
        } catch (GestionUsuarioException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Administrador {$usuario->correo} creado en PENDIENTE. Revisa el correo para activar la cuenta.");

        return self::SUCCESS;
    }

    private function validar(array $datos, array $reglas, array $mensajes = []): bool
    {
        $validador = Validator::make($datos, $reglas, $mensajes);
        foreach ($validador->errors()->all() as $error) {
            $this->error($error);
        }

        return $validador->passes();
    }
}
