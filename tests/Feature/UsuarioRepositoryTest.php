<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsuarioRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '9b1f6c1e-6d1a-4c55-9a3e-2f4c1d7e8a01';

    private const OTRO_ADMIN = '9b1f6c1e-6d1a-4c55-9a3e-2f4c1d7e8a02';

    private UsuarioRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new UsuarioRepository();
    }

    private function crearUsuario(string $correo, array $roles = ['ESTUDIANTE'], array $extra = []): Usuario
    {
        return $this->repo->crear([
            'codigo' => $extra['codigo'] ?? 'EST-'.strtoupper(strstr($correo, '@', true)),
            'nombres' => $extra['nombres'] ?? 'Ana',
            'apellidos' => $extra['apellidos'] ?? 'Pérez',
            'correo' => $correo,
        ], $roles);
    }

    public function test_crea_usuario_pendiente_normalizado_con_sus_roles(): void
    {
        $usuario = $this->repo->crear([
            'codigo' => ' est-001 ',
            'nombres' => ' Ana ',
            'apellidos' => 'Pérez',
            'correo' => ' Ana.Perez@Campus.EDU ',
        ], ['estudiante', 'DOCENTE', 'ESTUDIANTE'], self::ADMIN);

        $this->assertSame('PENDIENTE', $usuario->estado);
        $this->assertSame('MANUAL', $usuario->origen);
        $this->assertSame('EST-001', $usuario->codigo);
        $this->assertSame('Ana', $usuario->nombres);
        $this->assertSame('ana.perez@campus.edu', $usuario->correo);
        $this->assertSame(['DOCENTE', 'ESTUDIANTE'], $usuario->codigosRoles());
        $this->assertSame(self::ADMIN, $usuario->roles->first()->pivot->asignado_por);
    }

    public function test_detecta_correo_y_codigo_duplicados_sin_importar_mayusculas(): void
    {
        $usuario = $this->crearUsuario('ana@campus.edu', extra: ['codigo' => 'EST-100']);

        $this->assertTrue($this->repo->existeCorreo('ANA@campus.edu'));
        $this->assertFalse($this->repo->existeCorreo('ANA@campus.edu', $usuario->id));
        $this->assertTrue($this->repo->existeCodigo('est-100'));
        $this->assertFalse($this->repo->existeCodigo('est-100', $usuario->id));
    }

    public function test_id_que_no_es_uuid_se_trata_como_inexistente(): void
    {
        $usuario = $this->crearUsuario('ana@campus.edu');

        $this->assertNull($this->repo->buscarPorId('no-es-uuid'));
        $this->assertSame($usuario->id, $this->repo->buscarPorId($usuario->id)?->id);
        $this->assertTrue($this->repo->existeCorreo('ana@campus.edu', 'no-es-uuid'));
    }

    public function test_informa_roles_inexistentes(): void
    {
        $this->assertSame([], $this->repo->rolesInexistentes(['admin', 'ESTUDIANTE']));
        $this->assertSame(['DIRECTOR'], $this->repo->rolesInexistentes(['ADMIN', 'director']));
    }

    public function test_sincroniza_roles_y_conserva_la_asignacion_previa(): void
    {
        $usuario = $this->repo->crear([
            'codigo' => 'DOC-1', 'nombres' => 'Luis', 'apellidos' => 'Gómez', 'correo' => 'luis@campus.edu',
        ], ['ESTUDIANTE', 'DOCENTE'], self::ADMIN);

        $cambios = $this->repo->sincronizarRoles($usuario, ['DOCENTE', 'EMPLEADO'], self::OTRO_ADMIN);

        $this->assertSame(['agregados' => ['EMPLEADO'], 'quitados' => ['ESTUDIANTE']], $cambios);
        $this->assertSame(['DOCENTE', 'EMPLEADO'], $usuario->codigosRoles());

        $pivotes = $usuario->roles->keyBy('codigo');
        $this->assertSame(self::ADMIN, $pivotes['DOCENTE']->pivot->asignado_por);
        $this->assertSame(self::OTRO_ADMIN, $pivotes['EMPLEADO']->pivot->asignado_por);
    }

    public function test_da_de_baja_con_motivo_y_autor(): void
    {
        $usuario = $this->crearUsuario('baja@campus.edu');

        $this->repo->darDeBaja($usuario, '  Egresado  ', self::ADMIN);
        $usuario->refresh();

        $this->assertSame('INACTIVO', $usuario->estado);
        $this->assertSame('Egresado', $usuario->motivo_baja);
        $this->assertSame(self::ADMIN, $usuario->dado_baja_por);
        $this->assertNotNull($usuario->dado_baja_en);
    }

    public function test_pagina_y_filtra_por_texto_estado_y_rol(): void
    {
        $this->crearUsuario('ana@campus.edu', ['ESTUDIANTE'], ['nombres' => 'Ana']);
        $this->crearUsuario('carlos@campus.edu', ['DOCENTE'], ['nombres' => 'Carlos']);
        $inactivo = $this->crearUsuario('diego@campus.edu', ['ESTUDIANTE'], ['nombres' => 'Diego']);
        $this->repo->darDeBaja($inactivo, null, null);

        $this->assertSame(3, $this->repo->paginar([])->total());
        $this->assertSame(['carlos@campus.edu'], $this->repo->paginar(['buscar' => 'CARL'])->pluck('correo')->all());
        $this->assertSame(['carlos@campus.edu'], $this->repo->paginar(['rol' => 'docente'])->pluck('correo')->all());
        $this->assertSame(['diego@campus.edu'], $this->repo->paginar(['estado' => 'INACTIVO'])->pluck('correo')->all());

        // Los comodines de LIKE escritos por el usuario se buscan de forma literal
        $this->assertSame(0, $this->repo->paginar(['buscar' => '%'])->total());

        $pagina = $this->repo->paginar(['per_page' => 2, 'page' => 2]);
        $this->assertSame(1, $pagina->count());
        $this->assertSame(2, $pagina->lastPage());
        $this->assertSame(UsuarioRepository::POR_PAGINA_MAXIMO, $this->repo->paginar(['per_page' => 5000])->perPage());
    }
}
