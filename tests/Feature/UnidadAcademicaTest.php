<?php

namespace Tests\Feature;

use App\Models\Facultad;
use App\Models\Usuario;
use App\Repositories\UsuarioRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * INT-04: el unidad_id de un usuario debe ser una facultad activa de Catálogos.
 */
class UnidadAcademicaTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private const URL = 'https://catalogos.test/api/v1/catalogos';

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->admin = (new UsuarioRepository())->crear([
            'codigo' => 'ADM-1', 'nombres' => 'Laura', 'apellidos' => 'Mendoza', 'correo' => 'admin@campus.edu',
        ], ['ADMIN']);
        $this->admin->update(['estado' => 'ACTIVO']);
        $this->actuarComo($this->admin);
    }

    private function alta(?string $unidadId, string $correo = 'ana@campus.edu'): array
    {
        return [
            'codigo' => 'EST-'.strtoupper(strstr($correo, '@', true)),
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'correo' => $correo,
            'unidad_id' => $unidadId,
            'roles' => ['ESTUDIANTE'],
        ];
    }

    private function usarCatalogosHttp(): void
    {
        config(['usuarios.catalogos' => [
            'driver' => 'HTTP', 'url' => self::URL, 'api_key' => 'llave-de-prueba', 'timeout' => 1, 'cache_segundos' => 300,
        ]]);
    }

    // ---------- Cliente LOCAL ----------

    public function test_acepta_una_facultad_activa_y_rechaza_inactivas_o_inexistentes(): void
    {
        $activa = Facultad::create(['codigo' => 'FIA', 'nombre' => 'Ingeniería y Arquitectura', 'estado' => 'ACTIVO']);
        $inactiva = Facultad::create(['codigo' => 'FX', 'nombre' => 'Facultad cerrada', 'estado' => 'INACTIVO']);

        $this->postJson('/api/v1/usuarios', $this->alta(strtoupper($activa->id)))
            ->assertStatus(201)
            ->assertJsonPath('unidad_id', $activa->id); // Se guarda en minúsculas

        $this->postJson('/api/v1/usuarios', $this->alta($inactiva->id, 'luis@campus.edu'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_UNIDAD_INEXISTENTE');

        $this->postJson('/api/v1/usuarios', $this->alta((string) Str::uuid(), 'rosa@campus.edu'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_UNIDAD_INEXISTENTE');

        $this->postJson('/api/v1/usuarios', $this->alta(null, 'pedro@campus.edu'))->assertStatus(201);
    }

    public function test_lista_las_facultades_activas_para_el_formulario_de_la_pwa(): void
    {
        Facultad::create(['codigo' => 'FMA', 'nombre' => 'Medicina', 'estado' => 'ACTIVO']);
        $fia = Facultad::create(['codigo' => 'FIA', 'nombre' => 'Ingeniería y Arquitectura', 'estado' => 'ACTIVO']);
        Facultad::create(['codigo' => 'FX', 'nombre' => 'Facultad cerrada', 'estado' => 'INACTIVO']);

        $this->getJson('/api/v1/usuarios/unidades')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', ['id' => $fia->id, 'codigo' => 'FIA', 'nombre' => 'Ingeniería y Arquitectura'])
            ->assertJsonPath('data.1.codigo', 'FMA');

        // Solo administradores
        $this->withoutToken()->getJson('/api/v1/usuarios/unidades')->assertStatus(401);
    }

    public function test_listar_unidades_con_catalogos_caido_responde_503(): void
    {
        $this->usarCatalogosHttp();
        Http::fake(['*' => Http::response([], 500)]);

        $this->getJson('/api/v1/usuarios/unidades')
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'ERR_CATALOGOS_NO_DISPONIBLE');
    }

    // ---------- Cliente HTTP ----------

    public function test_cliente_http_recorre_las_paginas_envia_la_llave_y_usa_cache(): void
    {
        $this->usarCatalogosHttp();
        $buscada = (string) Str::uuid();

        Http::fake(function (Request $request) use ($buscada) {
            $pagina = (int) ($request->data()['pagina'] ?? 1);

            return Http::response([
                'data' => [['id' => $pagina === 2 ? $buscada : (string) Str::uuid(), 'codigo' => "F{$pagina}", 'nombre' => "Facultad {$pagina}", 'estado' => 'ACTIVO']],
                'meta' => ['pagina' => $pagina, 'por_pagina' => 100, 'ultima_pagina' => 2, 'total' => 2],
            ]);
        });

        $this->postJson('/api/v1/usuarios', $this->alta($buscada))->assertStatus(201);
        $this->postJson('/api/v1/usuarios', $this->alta($buscada, 'luis@campus.edu'))->assertStatus(201);

        Http::assertSentCount(2); // Dos páginas en la primera alta; la segunda usa la caché
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-API-Key', 'llave-de-prueba')
            && str_starts_with($r->url(), self::URL.'/facultades'));
    }

    public function test_si_catalogos_no_responde_rechaza_con_503_sin_crear_al_usuario(): void
    {
        $this->usarCatalogosHttp();
        Http::fake(['*' => Http::response(['error' => 'caído'], 500)]);

        $this->postJson('/api/v1/usuarios', $this->alta((string) Str::uuid()))
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'ERR_CATALOGOS_NO_DISPONIBLE');

        $this->assertFalse(Usuario::where('correo', 'ana@campus.edu')->exists());

        // Sin unidad no hace falta consultar Catálogos
        $this->postJson('/api/v1/usuarios', $this->alta(null))->assertStatus(201);
    }

    public function test_configuracion_http_incompleta_se_trata_como_no_disponible(): void
    {
        config(['usuarios.catalogos.driver' => 'HTTP', 'usuarios.catalogos.url' => null]);
        Http::fake();

        $this->postJson('/api/v1/usuarios', $this->alta((string) Str::uuid()))
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'ERR_CATALOGOS_NO_DISPONIBLE');

        Http::assertNothingSent();
    }

    public function test_un_driver_mal_escrito_solo_afecta_a_las_altas_con_unidad(): void
    {
        config(['usuarios.catalogos.driver' => 'CATALOGO']);

        $this->getJson('/api/v1/usuarios')->assertOk();
        $this->postJson('/api/v1/usuarios', $this->alta(null))->assertStatus(201);
        $this->postJson('/api/v1/usuarios', $this->alta((string) Str::uuid(), 'luis@campus.edu'))
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'ERR_CATALOGOS_NO_DISPONIBLE');
    }

    public function test_un_catalogo_vacio_no_queda_fijado_en_la_cache(): void
    {
        $this->postJson('/api/v1/usuarios', $this->alta((string) Str::uuid()))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_UNIDAD_INEXISTENTE');

        // Se cargan las facultades después: la siguiente alta ya las ve sin esperar a que expire la caché.
        $facultad = Facultad::create(['codigo' => 'FIA', 'nombre' => 'Ingeniería y Arquitectura', 'estado' => 'ACTIVO']);

        $this->postJson('/api/v1/usuarios', $this->alta($facultad->id, 'luis@campus.edu'))->assertStatus(201);
    }

    public function test_en_una_carga_csv_catalogos_caido_solo_afecta_a_las_filas_con_unidad(): void
    {
        $this->usarCatalogosHttp();
        Http::fake(['*' => Http::response([], 503)]);
        $unidad = (string) Str::uuid();

        $csv = "codigo,nombres,apellidos,correo,roles,unidad_id\n"
            ."EST-1,Ana,Pérez,ana@campus.edu,ESTUDIANTE,{$unidad}\n"
            ."EST-2,Luis,Gómez,luis@campus.edu,ESTUDIANTE,\n"
            ."EST-3,Rosa,Díaz,rosa@campus.edu,ESTUDIANTE,{$unidad}\n";

        $this->post('/api/v1/usuarios/importaciones', [
            'archivo' => UploadedFile::fake()->createWithContent('usuarios.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('creados', 1)
            ->assertJsonPath('fallidos', 2)
            ->assertJsonPath('errores.1.fila', 4);

        // Una sola consulta a Catálogos (2 intentos por el retry), no una por fila
        Http::assertSentCount(2);
    }
}
