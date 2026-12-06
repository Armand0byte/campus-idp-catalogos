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
