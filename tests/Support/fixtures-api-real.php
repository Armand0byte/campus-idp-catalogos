<?php

/**
 * Crea los usuarios y enlaces que usa frontend/src/__integration__/apiReal.spec.js y los escribe como JSON.
 * Pensado para una base de datos de DESARROLLO recién migrada (no usar en producción).
 *
 *   php tests/Support/fixtures-api-real.php > /tmp/fixtures.json
 */

use App\Models\TokenCuenta;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$sufijo = substr(bin2hex(random_bytes(4)), 0, 6);
$clave = 'ClaveInicial#2026';

$crear = function (string $alias, string $estado, string $rol) use ($sufijo, $clave): Usuario {
    $u = Usuario::create([
        'codigo' => strtoupper($alias).'-'.$sufijo,
        'nombres' => ucfirst($alias),
        'apellidos' => 'Integración',
        'correo' => "$alias.$sufijo@campus.test",
        'password' => $estado === 'PENDIENTE' ? null : Hash::make($clave),
        'estado' => $estado,
    ]);
    $u->roles()->attach($rol);

    return $u;
};

$token = function (Usuario $u, string $tipo, int $minutos): string {
    $plano = Str::random(64);
    TokenCuenta::create([
        'usuario_id' => $u->id,
        'tipo' => $tipo,
        'token_hash' => hash('sha256', $plano),
        'expira_en' => now()->addMinutes($minutos),
    ]);

    return $plano;
};

$admin = $crear('admin', 'ACTIVO', 'ADMIN');
$alumno = $crear('alumno', 'ACTIVO', 'ESTUDIANTE');
$cambia = $crear('cambia', 'ACTIVO', 'DOCENTE');
$olvida = $crear('olvida', 'ACTIVO', 'DOCENTE');
$restablece = $crear('restablece', 'ACTIVO', 'DOCENTE');
$pendiente = $crear('pendiente', 'PENDIENTE', 'ESTUDIANTE');

echo json_encode([
    'clave' => $clave,
    'admin' => ['correo' => $admin->correo],
    'alumno' => ['correo' => $alumno->correo],
    'cambia' => ['correo' => $cambia->correo],
    'olvida' => ['correo' => $olvida->correo],
    // Pedir un enlace nuevo invalida los anteriores, por eso restablecer usa otro usuario con su propio enlace.
    'restablece' => ['correo' => $restablece->correo, 'token' => $token($restablece, 'RECUPERACION', 30)],
    'pendiente' => ['correo' => $pendiente->correo, 'token' => $token($pendiente, 'ACTIVACION', 1440)],
    'sufijo' => $sufijo,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
