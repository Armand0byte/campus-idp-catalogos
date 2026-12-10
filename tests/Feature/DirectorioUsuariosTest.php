<?php

namespace Tests\Feature;

use App\Models\ClienteIntegracion;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * Directorio de solo lectura para los backends de los sistemas del campus (GET /integraciones/usuarios).
 */
class DirectorioUsuariosTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private const RUTA = '/api/v1/integraciones/usuarios';

    private const LLAVE = 'idp_llave-de-cursos-para-pruebas';

    protected function setUp(): void
    {
        parent::setUp();
        ClienteIntegracion::create([
            'codigo' => 'G03', 'nombre' => 'Cursos',
            'llave_sha256' => hash('sha256', self::LLAVE),
            'permisos' => [ClienteIntegracion::PERMISO_DIRECTORIO],
        ]);
    }

    private function usuario(string $codigo, string $nombres, string $apellidos, array $roles, string $estado = 'ACTIVO'): Usuario
    {
        $usuario = (new UsuarioRepository())->crear([
            'codigo' => $codigo, 'nombres' => $nombres, 'apellidos' => $apellidos,
            'correo' => strtolower($codigo).'@campus.edu',
        ], $roles);
        $usuario->update(['estado' => $estado]);

        return $usuario;
    }

    private function consultar(string $ruta = self::RUTA)
    {
        return $this->withHeader('X-API-Key', self::LLAVE)->getJson($ruta);
    }

    public function test_lista_ordenada_por_apellido_con_solo_los_campos_publicos(): void
    {
        $this->usuario('EST-1', 'Diego', 'Rivas', ['ESTUDIANTE']);
        $this->usuario('DOC-1', 'Laura', 'Gómez', ['DOCENTE', 'G04_BIBLIOTECARIO']);
        $this->usuario('DOC-2', 'Mario', 'Pineda', ['DOCENTE']);

        $respuesta = $this->consultar()->assertOk();

        $this->assertSame(['Gómez', 'Pineda', 'Rivas'], array_column($respuesta->json('data'), 'apellidos'));
        $this->assertSame(3, $respuesta->json('meta.total'));

        $laura = $respuesta->json('data.0');
        $this->assertSame(['id', 'codigo', 'nombres', 'apellidos', 'correo', 'estado', 'rol', 'roles', 'unidad_id'], array_keys($laura));
        $this->assertSame('DOCENTE', $laura['rol']);
        $this->assertSame(['DOCENTE', 'G04_BIBLIOTECARIO'], $laura['roles']);
    }

    public function test_filtra_por_rol_estado_busqueda_e_ids(): void
    {
        $diego = $this->usuario('EST-1', 'Diego', 'Rivas', ['ESTUDIANTE']);
        $sofia = $this->usuario('EST-2', 'Sofía', 'Castro', ['ESTUDIANTE'], 'PENDIENTE');
        $laura = $this->usuario('DOC-1', 'Laura', 'Gómez', ['DOCENTE']);
        $this->usuario('DOC-2', 'Mario', 'Pineda', ['DOCENTE'], 'INACTIVO');

        $docentesActivos = $this->consultar(self::RUTA.'?rol=docente&estado=ACTIVO')->assertOk()->json('data');
        $this->assertSame([$laura->id], array_column($docentesActivos, 'id'));

        $busqueda = $this->consultar(self::RUTA.'?buscar=rivas')->assertOk()->json('data');
        $this->assertSame([$diego->id], array_column($busqueda, 'id'));

        $porIds = $this->consultar(self::RUTA.'?ids='.$sofia->id.','.strtoupper($diego->id))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$diego->id, $sofia->id], array_column($porIds, 'id'));
    }

    public function test_valida_los_filtros(): void
    {
        $this->consultar(self::RUTA.'?ids=1,2')
            ->assertStatus(422)->assertJsonPath('error_code', 'ERR_VALIDACION');

        $muchos = implode(',', array_map(fn () => (string) Str::uuid(), range(1, 101)));
        $this->consultar(self::RUTA.'?ids='.$muchos)->assertStatus(422);

        $this->consultar(self::RUTA.'?estado=BORRADO')->assertStatus(422);
        $this->consultar(self::RUTA.'?per_page=500')->assertStatus(422);
    }

    public function test_detalle_de_un_usuario_y_404_si_no_existe(): void
    {
        $laura = $this->usuario('DOC-1', 'Laura', 'Gómez', ['DOCENTE']);

        $this->consultar(self::RUTA.'/'.$laura->id)
            ->assertOk()
            ->assertJsonPath('id', $laura->id)
            ->assertJsonPath('roles', ['DOCENTE'])
            ->assertJsonMissingPath('origen')
            ->assertJsonMissingPath('motivo_baja');

        $this->consultar(self::RUTA.'/'.Str::uuid())
            ->assertStatus(404)->assertJsonPath('error_code', 'ERR_USUARIO_NO_ENCONTRADO');
        $this->consultar(self::RUTA.'/no-es-uuid')->assertStatus(404);
    }

    public function test_exige_la_llave_de_un_sistema_y_no_acepta_sesion_de_administrador(): void
    {
        $this->getJson(self::RUTA)->assertStatus(401)->assertJsonPath('error_code', 'ERR_CREDENCIAL');
        $this->withHeader('X-API-Key', 'idp_inventada')->getJson(self::RUTA)->assertStatus(401);

        $admin = $this->usuario('ADM-1', 'Ana', 'Admin', ['ADMIN']);
        $this->withoutHeader('X-API-Key')->actuarComo($admin)->getJson(self::RUTA)->assertStatus(401);
    }

    public function test_una_llave_sin_permiso_de_directorio_recibe_403(): void
    {
        ClienteIntegracion::create([
            'codigo' => 'SOLO-ALTA', 'nombre' => 'Prueba',
            'llave_sha256' => hash('sha256', 'idp_solo-alta'),
            'permisos' => [ClienteIntegracion::PERMISO_ALTA],
        ]);

        $this->withHeader('X-API-Key', 'idp_solo-alta')->getJson(self::RUTA)
            ->assertStatus(403)->assertJsonPath('error_code', 'ERR_SIN_PERMISO');
    }
}
