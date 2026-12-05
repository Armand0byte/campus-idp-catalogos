<?php

namespace Tests\Feature;

use App\Events\ContrasenaRestablecida;
use App\Jobs\EnviarCorreoRecuperacionJob;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CuentaCicloVidaTest extends TestCase
{
    use RefreshDatabase;

    public function test_activa_cuenta_con_token_valido_y_bloquea_reuso(): void
    {
        $usuario = Usuario::create([
            'codigo' => 'EST-10001',
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'correo' => 'ana@campus.edu',
            'rol' => 'ESTUDIANTE',
            'estado' => 'PENDIENTE',
        ]);

        $tokenPlano = Str::random(64);
        TokenCuenta::create([
            'usuario_id' => $usuario->id,
            'tipo' => 'ACTIVACION',
            'token_hash' => hash('sha256', $tokenPlano),
            'expira_en' => now()->addHours(24),
        ]);

        $payload = [
            'token' => $tokenPlano,
            'password_nueva' => 'CampusSegura#2026',
            'password_confirmacion' => 'CampusSegura#2026',
        ];

        // 1. Activación exitosa
        $this->postJson('/api/v1/cuenta/activar', $payload)->assertOk();

        $usuario->refresh();
        $this->assertSame('ACTIVO', $usuario->estado);
        $this->assertTrue(Hash::check('CampusSegura#2026', $usuario->password));

        // 2. Reutilizar el mismo token devuelve 409 ERR_TOKEN_USADO
        $this->postJson('/api/v1/cuenta/activar', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_TOKEN_USADO');
    }

    public function test_rechaza_token_expirado_con_410(): void
    {
        $usuario = Usuario::create([
            'codigo' => 'EST-10002',
            'nombres' => 'Luis',
            'apellidos' => 'Gómez',
            'correo' => 'luis@campus.edu',
            'rol' => 'ESTUDIANTE',
            'estado' => 'PENDIENTE',
        ]);

        $tokenPlano = Str::random(64);
        TokenCuenta::create([
            'usuario_id' => $usuario->id,
            'tipo' => 'ACTIVACION',
            'token_hash' => hash('sha256', $tokenPlano),
            'expira_en' => now()->subMinute(),
        ]);

        $this->postJson('/api/v1/cuenta/activar', [
            'token' => $tokenPlano,
            'password_nueva' => 'CampusSegura#2026',
            'password_confirmacion' => 'CampusSegura#2026',
        ])
            ->assertStatus(410)
            ->assertJsonPath('error_code', 'ERR_TOKEN_EXPIRADO');
    }

    public function test_rechaza_clave_menor_a_12_caracteres(): void
    {
        $this->postJson('/api/v1/cuenta/activar', [
            'token' => Str::random(64),
            'password_nueva' => 'Corta#123',
            'password_confirmacion' => 'Corta#123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_POLITICA_CLAVE');
    }

    public function test_recuperacion_no_enumera_correos_y_solo_encola_para_activos(): void
    {
        Bus::fake();

        Usuario::create([
            'codigo' => 'DOC-20001',
            'nombres' => 'Marta',
            'apellidos' => 'Ruiz',
            'correo' => 'marta@campus.edu',
            'password' => Hash::make('ClaveInicial#2026'),
            'rol' => 'DOCENTE',
            'estado' => 'ACTIVO',
        ]);

        // Correo inexistente: responde 200 pero NO programa ningún envío
        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'noexiste@campus.edu'])
            ->assertOk();
        Bus::assertNothingDispatched();

        // Correo activo: responde 200 y programa el job en la cola prioritaria
        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'marta@campus.edu'])
            ->assertOk();
        Bus::assertDispatched(
            EnviarCorreoRecuperacionJob::class,
            fn ($job) => $job->correo === 'marta@campus.edu' && $job->queue === 'correos-prioritarios'
        );
    }

    public function test_restablecer_clave_dispara_el_evento_contrasena_restablecida(): void
    {
        // Solo se falsea este evento; los eventos de Eloquent (UUID del modelo) siguen activos
        Event::fake([ContrasenaRestablecida::class]);

        $usuario = Usuario::create([
            'codigo' => 'DOC-20002',
            'nombres' => 'Rosa',
            'apellidos' => 'Díaz',
            'correo' => 'rosa@campus.edu',
            'password' => Hash::make('ClaveVieja#2026'),
            'rol' => 'DOCENTE',
            'estado' => 'ACTIVO',
        ]);

        $tokenPlano = Str::random(64);
        TokenCuenta::create([
            'usuario_id' => $usuario->id,
            'tipo' => 'RECUPERACION',
            'token_hash' => hash('sha256', $tokenPlano),
            'expira_en' => now()->addMinutes(30),
        ]);

        $this->postJson('/api/v1/cuenta/restablecer', [
            'token' => $tokenPlano,
            'password_nueva' => 'NuevaClave#2026x',
            'password_confirmacion' => 'NuevaClave#2026x',
        ])->assertOk();

        $this->assertTrue(Hash::check('NuevaClave#2026x', $usuario->fresh()->password));
        Event::assertDispatched(
            ContrasenaRestablecida::class,
            fn ($evento) => $evento->usuarioId === $usuario->id && $evento->motivo === 'RECUPERACION_CLAVE'
        );
    }

    public function test_restablecer_con_token_invalido_no_dispara_el_evento(): void
    {
        Event::fake([ContrasenaRestablecida::class]);

        $this->postJson('/api/v1/cuenta/restablecer', [
            'token' => Str::random(64),
            'password_nueva' => 'NuevaClave#2026x',
            'password_confirmacion' => 'NuevaClave#2026x',
        ])
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');

        Event::assertNotDispatched(ContrasenaRestablecida::class);
    }
}
