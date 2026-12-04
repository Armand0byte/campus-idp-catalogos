<?php

namespace Tests\Feature;

use App\Mail\RecuperarClaveMail;
use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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
        Mail::fake();

        Usuario::create([
            'codigo' => 'DOC-20001',
            'nombres' => 'Marta',
            'apellidos' => 'Ruiz',
            'correo' => 'marta@campus.edu',
            'password' => Hash::make('ClaveInicial#2026'),
            'rol' => 'DOCENTE',
            'estado' => 'ACTIVO',
        ]);

        // Correo inexistente: responde 200 pero NO encola correo
        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'noexiste@campus.edu'])
            ->assertOk();
        Mail::assertNothingQueued();

        // Correo activo: responde 200 y encola RecuperarClaveMail
        $this->postJson('/api/v1/cuenta/recuperar', ['correo' => 'marta@campus.edu'])
            ->assertOk();
        Mail::assertQueued(RecuperarClaveMail::class, fn ($mail) => $mail->hasTo('marta@campus.edu'));
    }
}
