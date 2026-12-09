<?php

namespace Tests\Feature;

use App\Jobs\EnviarCorreoActivacionJob;
use App\Models\Bitacora;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use App\Services\ImportacionUsuariosService;
use App\Services\NotificacionCuentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

class ImportacionUsuariosTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->admin = (new UsuarioRepository())->crear([
            'codigo' => 'ADM-1', 'nombres' => 'Laura', 'apellidos' => 'Mendoza', 'correo' => 'admin@campus.edu',
        ], ['ADMIN']);
        $this->admin->update(['estado' => 'ACTIVO']);
    }

    private function importar(string $contenido, string $nombre = 'usuarios.csv'): TestResponse
    {
        return $this->actuarComo($this->admin)->post(
            '/api/v1/usuarios/importaciones',
            ['archivo' => UploadedFile::fake()->createWithContent($nombre, $contenido)],
            ['Accept' => 'application/json'],
        );
    }

    public function test_importa_filas_validas_y_reporta_las_fallidas(): void
    {
        $csv = implode("\n", [
            'codigo,nombres,apellidos,correo,roles,unidad_id',
            'EST-2026045,Ana Sofía,Hernández,Ana@Campus.edu,ESTUDIANTE,',
            'DOC-104,Carlos,Rivas,carlos@campus.edu,DOCENTE|estudiante,',
            'EST-2026046,Luis,Gómez,correo-invalido,ESTUDIANTE,',
            'EST-2026047,Rosa,Díaz,ana@campus.edu,ESTUDIANTE,',
            'EST-2026048,Marta,Ruiz,marta@campus.edu,DIRECTOR,',
            'EST-2026049,Pedro,López,pedro@campus.edu,,',
            'EST-2026050,Faltan columnas',
            '',
        ]);

        $this->importar($csv)
            ->assertOk()
            ->assertJsonPath('total_filas', 7)
            ->assertJsonPath('creados', 2)
            ->assertJsonPath('fallidos', 5)
            ->assertJsonPath('correos_encolados', 2)
            ->assertJsonPath('errores.0.fila', 4)
            ->assertJsonPath('errores.1.motivo', 'Ya existe una cuenta registrada con ese correo.')
            ->assertJsonPath('errores.2.motivo', 'Uno o más roles no existen.')
            ->assertJsonPath('errores.3.fila', 7)
            ->assertJsonPath('errores.4.correo', '-');

        $carlos = Usuario::where('correo', 'carlos@campus.edu')->sole();
        $this->assertSame('CSV', $carlos->origen);
        $this->assertSame(['DOCENTE', 'ESTUDIANTE'], $carlos->codigosRoles());
        Bus::assertDispatchedTimes(EnviarCorreoActivacionJob::class, 2);

        $resumen = Bitacora::where('accion', 'IMPORTACION_CSV')->sole();
        $this->assertSame($this->admin->id, $resumen->actor_id);
        $this->assertSame(['archivo', 'sha256', 'total_filas', 'creados', 'fallidos'], array_keys($resumen->datos));
        $this->assertSame(2, Bitacora::where('accion', 'USUARIO_CREADO')->count());
    }

    public function test_acepta_el_formato_del_frontend_con_columna_rol_punto_y_coma_bom_y_windows_1252(): void
    {
        $csv = "\xEF\xBB\xBF"."CODIGO;Nombres;Apellidos;Correo;Rol\r\nEST-1;Ana;Pérez;ana@campus.edu;ESTUDIANTE\r\n";
        $this->importar($csv)->assertOk()->assertJsonPath('creados', 1);

        $ansi = mb_convert_encoding("codigo,nombres,apellidos,correo,rol\nEST-2,José,Muñoz,jose@campus.edu,DOCENTE\n", 'Windows-1252', 'UTF-8');
        $this->importar($ansi)->assertOk()->assertJsonPath('creados', 1);

        $this->assertSame('Muñoz', Usuario::where('correo', 'jose@campus.edu')->value('apellidos'));
    }

    public function test_rechaza_el_archivo_completo_si_detecta_csv_injection(): void
    {
        $csv = implode("\n", [
            'codigo,nombres,apellidos,correo,roles',
            'EST-1,Ana,Pérez,ana@campus.edu,ESTUDIANTE',
            'EST-2,=HYPERLINK("http://malo"),López,luis@campus.edu,ESTUDIANTE',
            'EST-3,Rosa, @SUM(1+1),rosa@campus.edu,ESTUDIANTE',
        ]);

        $this->importar($csv)
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_CSV_INYECCION')
            ->assertJsonPath('detalle.filas', [3, 4]);

        $this->assertSame(1, Usuario::count()); // Solo el administrador
        Bus::assertNotDispatched(EnviarCorreoActivacionJob::class);
    }

    public function test_rechaza_estructura_invalida(): void
    {
        $this->importar("codigo,nombres,correo,roles,extra\nEST-1,Ana,ana@campus.edu,ESTUDIANTE,x\n")
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_CSV_ESTRUCTURA')
            ->assertJsonPath('detalle.faltantes', ['apellidos'])
            ->assertJsonPath('detalle.desconocidas', ['extra']);

        $this->importar("codigo,nombres,apellidos,correo,rol,roles\nEST-1,Ana,Pérez,ana@campus.edu,ESTUDIANTE,DOCENTE\n")
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_CSV_ESTRUCTURA');

        $this->importar("codigo,nombres,apellidos,correo,roles\n")
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_CSV_ESTRUCTURA');
    }

    public function test_rechaza_archivos_que_superan_el_limite_de_filas(): void
    {
        $filas = ['codigo,nombres,apellidos,correo,roles'];
        for ($i = 0; $i <= ImportacionUsuariosService::FILAS_MAXIMAS; $i++) {
            $filas[] = "E-{$i},A,B,u{$i}@campus.edu,ESTUDIANTE";
        }

        $this->importar(implode("\n", $filas))
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_CSV_ESTRUCTURA');

        $this->assertSame(1, Usuario::count());
    }

    public function test_rechaza_archivos_con_codificaciones_mezcladas(): void
    {
        // "José" en UTF-8 y "Muñoz" en Windows-1252 dentro del mismo archivo
        $csv = "codigo,nombres,apellidos,correo,roles\nEST-1,José,Pérez,jose@campus.edu,ESTUDIANTE\nEST-2,Ana,Mu\xF1oz,ana@campus.edu,ESTUDIANTE\n";

        $this->importar($csv)
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_CSV_ESTRUCTURA');

        $this->importar("\xEF\xBB\xBF".$csv)->assertStatus(400);
        $this->assertSame(1, Usuario::count());
    }

    public function test_una_comilla_sin_cerrar_se_reporta_y_no_crea_un_usuario_mezclado(): void
    {
        $csv = implode("\n", [
            'codigo,nombres,apellidos,correo,roles',
            'EST-3,"Ana,Pérez,ana@campus.edu,ESTUDIANTE',
            'EST-4,Luis",López,luis@campus.edu,ESTUDIANTE',
        ]);

        $this->importar($csv)
            ->assertOk()
            ->assertJsonPath('creados', 0)
            ->assertJsonPath('fallidos', 1);

        $this->assertSame(1, Usuario::count());
    }

    public function test_si_falla_el_correo_tras_crear_la_fila_la_carga_continua_con_aviso(): void
    {
        // Simula QUEUE_CONNECTION=sync con el servidor de correo caído: el envío falla al confirmar la fila.
        $this->app->instance(NotificacionCuentaService::class, new class extends NotificacionCuentaService
        {
            public function programarActivacion(string $usuarioId, string $correo, string $nombres): void
            {
                if ($correo === 'falla@campus.edu') {
                    DB::afterCommit(fn () => throw new RuntimeException('SMTP no disponible'));
                }
            }
        });

        $csv = "codigo,nombres,apellidos,correo,roles\nEST-1,Ana,Pérez,falla@campus.edu,ESTUDIANTE\nEST-2,Luis,Gómez,luis@campus.edu,ESTUDIANTE\n";

        $this->importar($csv)
            ->assertOk()
            ->assertJsonPath('creados', 2)
            ->assertJsonPath('fallidos', 0)
            ->assertJsonPath('correos_encolados', 1)
            ->assertJsonPath('avisos.0.fila', 2);

        $this->assertSame(1, Bitacora::where('accion', 'IMPORTACION_CSV')->count());
    }

    public function test_navegar_por_el_listado_no_consume_el_limite_de_importaciones(): void
    {
        $this->actuarComo($this->admin);
        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/v1/usuarios')->assertOk();
        }

        $this->importar("codigo,nombres,apellidos,correo,roles\nEST-1,Ana,Pérez,ana@campus.edu,ESTUDIANTE\n")->assertOk();
    }

    public function test_valida_el_archivo_adjunto_y_el_permiso(): void
    {
        $this->actuarComo($this->admin)
            ->postJson('/api/v1/usuarios/importaciones', [])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDACION');

        $this->importar('%PDF-1.4 contenido', 'usuarios.pdf')->assertStatus(422);

        $docente = (new UsuarioRepository())->crear([
            'codigo' => 'DOC-1', 'nombres' => 'Carlos', 'apellidos' => 'Rivas', 'correo' => 'docente@campus.edu',
        ], ['DOCENTE']);
        $docente->update(['estado' => 'ACTIVO']);

        $this->actuarComo($docente)
            ->post('/api/v1/usuarios/importaciones', ['archivo' => UploadedFile::fake()->createWithContent('u.csv', "a\n")], ['Accept' => 'application/json'])
            ->assertStatus(403);
    }
}
