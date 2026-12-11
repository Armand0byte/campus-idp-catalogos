<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guardián de D-04: un `throttle:N,M` sin nombre usa la misma clave (IP) en todas las rutas que lo declaran,
 * así que activar, recuperar, cambiar clave o el listado de usuarios se gastarían el cupo entre sí.
 */
class LimitesPeticionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_ninguna_ruta_usa_un_limite_sin_nombre_que_se_comparta(): void
    {
        $sinNombre = [];
        foreach (Route::getRoutes() as $ruta) {
            foreach ($ruta->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^throttle:\d+(,\d+)?$/', $middleware)) {
                    $sinNombre[] = $ruta->methods()[0].' /'.$ruta->uri().'  →  '.$middleware;
                }
            }
        }

        $this->assertSame([], $sinNombre, "Estas rutas comparten contador. Agrega un nombre: throttle:N,M,nombre\n".implode("\n", $sinNombre));
    }

    public function test_cada_ruta_de_cuenta_tiene_su_propio_cupo(): void
    {
        $cuerpo = ['token' => str_repeat('a', 64), 'password_nueva' => 'NuevaClave#2026x', 'password_confirmacion' => 'NuevaClave#2026x'];

        // Agotar activar (10) no debe tocar recuperar (5) ni restablecer (10).
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/cuenta/activar', $cuerpo);
        }
        // D-05: el 429 usa el formato estándar de error de la API, no el `{message}` por defecto de Laravel.
        $this->postJson('/api/v1/cuenta/activar', $cuerpo)->assertStatus(429)
            ->assertJsonPath('error_code', 'ERR_LIMITE_PETICIONES')->assertJsonStructure(['error_code', 'mensaje', 'detalle']);

        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'x@ues.edu.sv'])->assertOk();
        $this->postJson('/api/v1/cuenta/restablecer', $cuerpo)->assertStatus(400);
    }
}
