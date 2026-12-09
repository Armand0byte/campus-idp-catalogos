<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogosTest extends TestCase
{
    use RefreshDatabase;

    private const LLAVE = 'llave-ficticia-para-pruebas-de-catalogos';

    protected function setUp(): void
    {
        parent::setUp();

        config(['catalogos.llaves_sha256' => [hash('sha256', self::LLAVE)]]);
        $this->artisan('catalogos:importar')->assertSuccessful();
        $this->artisan('catalogos:escuela', [
            'codigo' => 'EISI', '--nombre' => 'Escuela de Ingeniería de Sistemas Informáticos', '--plan' => 4124,
        ])->assertSuccessful();
    }

    public function test_filtra_materias_por_paridad_y_paginas(): void
    {
        $ruta = '/api/v1/catalogos/escuelas/EISI/materias';
        $impar = $this->withHeader('X-API-Key', self::LLAVE)->getJson($ruta.'?ciclo=impar&por_pagina=100');
        $impar->assertOk()->assertJsonPath('plan.plan_id', 4124)->assertJsonPath('meta.total', 31);
        foreach ($impar->json('data') as $materia) {
            $this->assertSame(1, $materia['ciclo'] % 2);
        }

        $par = $this->getJson($ruta.'?ciclo=par&pagina=2&por_pagina=5');
        $par->assertOk()->assertJsonPath('meta.total', 34)->assertJsonPath('meta.pagina', 2)->assertJsonCount(5, 'data');
        foreach ($par->json('data') as $materia) {
            $this->assertGreaterThan(0, $materia['ciclo']);
            $this->assertNotSame(100, $materia['ciclo']);
            $this->assertSame(0, $materia['ciclo'] % 2);
        }
    }

    public function test_expone_la_jerarquia_organizativa_y_los_planes_por_carrera(): void
    {
        $this->getJson('/api/v1/catalogos/unidades')
            ->assertUnauthorized()->assertJsonPath('error_code', 'ERR_CREDENCIAL');

        $facultades = $this->withHeader('X-API-Key', self::LLAVE)
            ->getJson('/api/v1/catalogos/unidades?tipo=facultad')
            ->assertOk()->assertJsonPath('data.0.tipo', 'FACULTAD');
        $facultadId = $facultades->json('data.0.id');

        $escuelas = $this->getJson('/api/v1/catalogos/unidades?unidad_padre_id='.$facultadId)
            ->assertOk()->assertJsonPath('data.0.tipo', 'ESCUELA');
        $escuelaId = $escuelas->json('data.0.id');

        $carreras = $this->getJson('/api/v1/catalogos/carreras?unidad_id='.$escuelaId)
            ->assertOk()->assertJsonPath('data.0.codigo', 'I00515');
        $carreraId = $carreras->json('data.0.id');

        $this->getJson('/api/v1/catalogos/carreras/'.$carreraId.'/planes')
            ->assertOk()->assertJsonPath('data.0.plan_id', 4124);
    }

    public function test_registra_unidades_operativas_y_rechaza_ciclos(): void
    {
        $this->artisan('catalogos:unidad', [
            'codigo' => 'RECTORIA',
            '--tipo' => 'ADMINISTRATIVA',
            '--nombre' => 'Rectoría',
        ])->assertSuccessful();

        $rectoriaId = DB::table('unidades_organizativas')->where('codigo', 'RECTORIA')->value('id');
        $this->artisan('catalogos:unidad', [
            'codigo' => 'COLECTURIA',
            '--tipo' => 'COLECTURIA',
            '--nombre' => 'Colecturía',
            '--padre' => $rectoriaId,
        ])->assertSuccessful();

        $colecturiaId = DB::table('unidades_organizativas')->where('codigo', 'COLECTURIA')->value('id');
        $this->artisan('catalogos:unidad', [
            'codigo' => 'RECTORIA',
            '--tipo' => 'ADMINISTRATIVA',
            '--nombre' => 'Rectoría',
            '--padre' => $colecturiaId,
        ])->assertFailed();
        $this->artisan('catalogos:unidad', [
            'codigo' => 'RECTORIA',
            '--tipo' => 'ADMINISTRATIVA',
            '--inactivar' => true,
        ])->assertFailed();

        $escuelaId = DB::table('unidades_organizativas')->where('tipo', 'ESCUELA')->where('codigo', 'EISI')->value('id');
        $this->withHeader('X-API-Key', self::LLAVE);
        $this->artisan('catalogos:carrera', [
            'codigo' => 'X99999',
            '--nombre' => 'Carrera de prueba',
            '--unidad' => $escuelaId,
        ])->assertSuccessful();
        $this->getJson('/api/v1/catalogos/carreras?unidad_id='.$escuelaId)
            ->assertOk()->assertJsonCount(2, 'data');
        $this->artisan('catalogos:carrera', [
            'codigo' => 'X99999',
            '--unidad' => $escuelaId,
            '--desasociar' => true,
        ])->assertSuccessful();
        $this->getJson('/api/v1/catalogos/carreras?unidad_id='.$escuelaId)
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_exige_la_llave_en_la_api_y_solo_muestra_la_vista_si_se_configura(): void
    {
        $this->getJson('/api/v1/catalogos/escuelas')->assertUnauthorized()->assertJsonPath('error_code', 'ERR_CREDENCIAL');
        $this->get('/catalogos')->assertNotFound();

        $this->app->instance('env', 'local');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/catalogos')->assertOk();
        $this->withHeader('X-Forwarded-For', '192.0.2.1')->get('/catalogos')->assertNotFound();

        config(['catalogos.demo' => true]);
        $this->get('/catalogos?escuela=EISI&ciclo=par')->assertOk()->assertSee('Materias · 34');
        $this->getJson('/api/v1/catalogos/escuelas')->assertUnauthorized();
    }

    public function test_reimportar_conserva_la_escuela_y_las_materias_no_se_duplican(): void
    {
        $this->artisan('catalogos:importar')->assertSuccessful();
        $this->assertSame(67, DB::table('materias_plan')->where('plan_id', 4124)->count());
        $this->withHeader('X-API-Key', self::LLAVE)->getJson('/api/v1/catalogos/escuelas/EISI/plan')
            ->assertOk()->assertJsonPath('data.plan_id', 4124);
        $this->getJson('/api/v1/catalogos/escuelas/EISI/materias?ciclo=2')->assertUnprocessable();

        $this->artisan('catalogos:escuela', ['codigo' => 'EISI', '--inactivar' => true])->assertSuccessful();
        $this->getJson('/api/v1/catalogos/escuelas/EISI/plan')->assertNotFound();
    }
}
