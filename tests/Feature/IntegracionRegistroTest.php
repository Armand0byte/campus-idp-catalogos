<?php

namespace Tests\Feature;

use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Bitacora;
use App\Models\Facultad;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * INT-01: Registro Académico da de alta estudiantes con su llave X-API-Key.
 */
class IntegracionRegistroTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private const LLAVE = 'llave-ficticia-de-registro-para-pruebas';

    private const RUTA = '/api/v1/integraciones/registro/estudiantes';

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        config(['usuarios.integraciones.registro.llaves_sha256' => [hash('sha256', self::LLAVE)]]);
    }

    private function estudiante(array $cambios = []): array
    {
        return [
            'codigo' => 'HM21001',
            'nombres' => 'Ana Sofía',
            'apellidos' => 'Hernández',
            'correo' => 'hm21001@campus.edu',
            ...$cambios,
        ];
    }

    private function enviar(array $datos, string $llave = self::LLAVE): TestResponse
    {
        return $this->withHeader('X-API-Key', $llave)->postJson(self::RUTA, $datos);
    }

    public function test_crea_al_estudiante_pendiente_con_rol_estudiante_y_registra_la_integracion(): void
    {
        $facultad = Facultad::create(['codigo' => 'FIA', 'nombre' => 'Ingeniería y Arquitectura', 'estado' => 'ACTIVO']);

        $this->enviar($this->estudiante(['unidad_id' => $facultad->id]))
            ->assertStatus(201)
            ->assertJsonPath('codigo', 'HM21001')
            ->assertJsonPath('estado', 'PENDIENTE')
            ->assertJsonPath('unidad_id', $facultad->id)
            ->assertJsonMissingPath('roles')
            ->assertJsonMissingPath('motivo_baja');

        $usuario = Usuario::where('codigo', 'HM21001')->sole();
        $this->assertSame('REGISTRO', $usuario->origen);
        $this->assertSame(['ESTUDIANTE'], $usuario->codigosRoles());
        Bus::assertDispatched(EnviarCorreoActivacionJob::class);

        $registro = Bitacora::where('accion', 'USUARIO_CREADO')->sole();
        $this->assertSame('INTEGRACION', $registro->actor_tipo);
        $this->assertSame('REGISTRO', $registro->actor_id);
    }

    public function test_un_reenvio_de_la_misma_alta_devuelve_la_cuenta_existente_sin_duplicar(): void
    {
        $id = $this->enviar($this->estudiante())->assertStatus(201)->json('id');

        $this->enviar($this->estudiante(['codigo' => 'hm21001', 'correo' => 'HM21001@campus.edu']))
            ->assertOk()
            ->assertJsonPath('id', $id);

        $this->assertSame(1, Usuario::count());
        Bus::assertDispatchedTimes(EnviarCorreoActivacionJob::class, 1);
    }

    public function test_codigo_o_correo_de_otra_persona_responde_409(): void
    {
        $this->enviar($this->estudiante())->assertStatus(201);

        $this->enviar($this->estudiante(['correo' => 'otro@campus.edu']))
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_CODIGO_DUPLICADO');

        $this->enviar($this->estudiante(['codigo' => 'HM21999']))
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_CORREO_DUPLICADO');
    }

    public function test_no_permite_elegir_roles_y_valida_los_datos(): void
    {
        $this->enviar($this->estudiante(['roles' => ['ADMIN']]))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDACION')
            ->assertJsonStructure(['detalle' => ['roles']]);

        $this->enviar($this->estudiante(['correo' => 'no-es-correo', 'unidad_id' => 'x']))
            ->assertStatus(422)
            ->assertJsonStructure(['detalle' => ['correo', 'unidad_id']]);

        $this->enviar($this->estudiante(['unidad_id' => (string) Str::uuid()]))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_UNIDAD_INEXISTENTE');

        $this->assertSame(0, Usuario::count());
    }

    public function test_rechaza_llave_ausente_o_invalida_y_no_acepta_sesion_de_administrador(): void
    {
        $this->postJson(self::RUTA, $this->estudiante())
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_CREDENCIAL');

        $this->enviar($this->estudiante(), 'llave-equivocada')->assertStatus(401);

        $admin = (new UsuarioRepository())->crear([
            'codigo' => 'ADM-1', 'nombres' => 'Laura', 'apellidos' => 'Mendoza', 'correo' => 'admin@campus.edu',
        ], ['ADMIN']);
        $admin->update(['estado' => 'ACTIVO']);

        // Sesión de administrador sin llave: withHeader() persiste entre peticiones, así que se quita.
        $this->withoutHeader('X-API-Key')
            ->actuarComo($admin)
            ->postJson(self::RUTA, $this->estudiante())
            ->assertStatus(401);
        $this->assertFalse(Usuario::where('codigo', 'HM21001')->exists());
    }

    public function test_no_reconoce_ni_expone_cuentas_que_no_creo_registro(): void
    {
        $docente = (new UsuarioRepository())->crear([
            'codigo' => 'DOC-104', 'nombres' => 'Carlos', 'apellidos' => 'Rivas', 'correo' => 'carlos@campus.edu',
        ], ['DOCENTE']);

        $this->enviar($this->estudiante(['codigo' => 'DOC-104', 'correo' => 'carlos@campus.edu']))
            ->assertStatus(409)
            ->assertJsonMissingPath('id')
            ->assertJsonMissingPath('nombres');

        $this->assertSame(['DOCENTE'], $docente->refresh()->codigosRoles());
    }

    public function test_sin_llaves_configuradas_nadie_puede_usar_la_integracion(): void
    {
        config(['usuarios.integraciones.registro.llaves_sha256' => []]);

        $this->enviar($this->estudiante())->assertStatus(401);
    }
}
