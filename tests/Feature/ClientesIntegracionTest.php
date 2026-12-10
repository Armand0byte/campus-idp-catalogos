<?php

namespace Tests\Feature;

use App\Models\ClienteIntegracion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Llaves X-API-Key por sistema del campus: comandos integraciones:* y su efecto en la API.
 */
class ClientesIntegracionTest extends TestCase
{
    use RefreshDatabase;

    private const DIRECTORIO = '/api/v1/integraciones/usuarios';

    /** Ejecuta el comando y devuelve la llave que imprimió. */
    private function llaveDe(string $comando, array $argumentos): string
    {
        $this->assertSame(0, Artisan::call($comando, $argumentos));
        preg_match('/X-API-Key: (idp_[0-9a-f]{64})/', Artisan::output(), $m);
        $this->assertNotEmpty($m, 'El comando debe imprimir la llave');

        return $m[1];
    }

    public function test_crear_cliente_muestra_la_llave_una_vez_y_guarda_solo_su_hash(): void
    {
        $llave = $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'g04', 'nombre' => 'Biblioteca']);

        $cliente = ClienteIntegracion::sole();
        $this->assertSame('G04', $cliente->codigo);
        $this->assertSame([ClienteIntegracion::PERMISO_DIRECTORIO], $cliente->permisos);
        $this->assertSame(hash('sha256', $llave), $cliente->llave_sha256);
        $this->assertStringNotContainsString($llave, json_encode($cliente->getAttributes()));
        $this->assertArrayNotHasKey('llave_sha256', $cliente->toArray());

        $this->withHeader('X-API-Key', $llave)->getJson(self::DIRECTORIO)->assertOk();
    }

    public function test_la_opcion_alta_agrega_el_permiso_de_registro(): void
    {
        $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'REGISTRO', 'nombre' => 'Registro Académico', '--alta' => true]);

        $this->assertSame(ClienteIntegracion::PERMISOS, ClienteIntegracion::sole()->permisos);
    }

    public function test_crear_cliente_rechaza_codigos_invalidos_o_repetidos(): void
    {
        $this->artisan('integraciones:crear-cliente', ['codigo' => 'g 04!', 'nombre' => 'X'])->assertFailed();

        $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'G04', 'nombre' => 'Biblioteca']);
        $this->artisan('integraciones:crear-cliente', ['codigo' => 'g04', 'nombre' => 'Otra'])
            ->expectsOutputToContain('integraciones:rotar G04')
            ->assertFailed();

        $this->assertSame(1, ClienteIntegracion::count());
    }

    public function test_revocar_corta_solo_a_ese_sistema_y_rotar_entrega_una_llave_nueva(): void
    {
        $biblioteca = $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'G04', 'nombre' => 'Biblioteca']);
        $mensajeria = $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'G07', 'nombre' => 'Mensajería']);

        $this->artisan('integraciones:revocar', ['codigo' => 'g04'])->assertSuccessful();
        $this->withHeader('X-API-Key', $biblioteca)->getJson(self::DIRECTORIO)
            ->assertStatus(401)->assertJsonPath('error_code', 'ERR_CREDENCIAL');
        $this->withHeader('X-API-Key', $mensajeria)->getJson(self::DIRECTORIO)->assertOk();

        $nueva = $this->llaveDe('integraciones:rotar', ['codigo' => 'G04']);
        $this->assertNotSame($biblioteca, $nueva);
        $this->withHeader('X-API-Key', $biblioteca)->getJson(self::DIRECTORIO)->assertStatus(401);
        $this->withHeader('X-API-Key', $nueva)->getJson(self::DIRECTORIO)->assertOk();

        $this->artisan('integraciones:revocar', ['codigo' => 'G99'])->assertFailed();
        $this->artisan('integraciones:rotar', ['codigo' => 'G99'])->assertFailed();
    }

    public function test_listar_no_muestra_llaves_ni_hashes(): void
    {
        $llave = $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'G04', 'nombre' => 'Biblioteca']);

        Artisan::call('integraciones:listar');
        $salida = Artisan::output();

        $this->assertStringContainsString('G04', $salida);
        $this->assertStringContainsString('nunca', $salida);
        $this->assertStringNotContainsString($llave, $salida);
        $this->assertStringNotContainsString(hash('sha256', $llave), $salida);
    }

    public function test_registra_el_ultimo_uso_de_la_llave(): void
    {
        $llave = $this->llaveDe('integraciones:crear-cliente', ['codigo' => 'G04', 'nombre' => 'Biblioteca']);
        $this->assertNull(ClienteIntegracion::sole()->ultimo_uso_en);

        $this->withHeader('X-API-Key', $llave)->getJson(self::DIRECTORIO)->assertOk();

        $this->assertNotNull(ClienteIntegracion::sole()->ultimo_uso_en);
    }
}
