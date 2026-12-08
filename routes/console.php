<?php

use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
use App\Services\NotificacionCuentaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('dev:activar-demo {correo=ana.demo@campus.edu}', function (string $correo, CuentaCicloVidaService $service) {
    $usuario = Usuario::firstOrCreate(
        ['correo' => strtolower($correo)],
        [
            'codigo' => 'EST-'.random_int(10000, 99999),
            'nombres' => 'Ana',
            'apellidos' => 'Demo',
            'estado' => 'PENDIENTE',
        ]
    );

    if ($usuario->wasRecentlyCreated) {
        $usuario->roles()->attach('ESTUDIANTE');
    }

    if ($usuario->estado !== 'PENDIENTE') {
        $this->warn("{$usuario->correo} ya no está PENDIENTE; no se emite una nueva activación.");

        return;
    }

    $service->emitirActivacion($usuario);
    $this->info('Correo de activación enviado a la cola ('.config('queue.default')."), destinatario: {$usuario->correo}.");
})->purpose('Crea un usuario demo PENDIENTE y emite su correo de activación');

Artisan::command('dev:admin {correo?}', function (?string $correo = null) {
    if (! app()->environment('local', 'testing')) {
        $this->error('Este comando solo se usa con APP_ENV=local.');

        return 1;
    }

    $correo = strtolower(trim($correo ?? (string) config('usuarios.auth_provisional.correo')));

    if (! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $this->error('Indica un correo válido como argumento o en IDP_AUTH_PROVISIONAL_CORREO.');

        return 1;
    }

    $usuario = Usuario::firstOrCreate(
        ['correo' => $correo],
        ['codigo' => 'ADM-DEV-'.random_int(1000, 9999), 'nombres' => 'Admin', 'apellidos' => 'Desarrollo']
    );

    // Si se reutiliza una cuenta que quedó PENDIENTE o dada de baja en pruebas, se reactiva.
    $usuario->update([
        'estado' => 'ACTIVO',
        'activado_en' => $usuario->activado_en ?? now(),
        'dado_baja_en' => null,
        'dado_baja_por' => null,
        'motivo_baja' => null,
    ]);
    $usuario->roles()->syncWithoutDetaching(['ADMIN']);

    $this->info("Administrador de desarrollo listo: {$usuario->correo}. Úsalo con IDP_AUTH_PROVISIONAL=true y su token.");
})->purpose('Crea (o reutiliza) un usuario ADMIN activo para probar /api/v1/usuarios sin el login de CU-01');

Artisan::command('dev:activar-lote {cantidad=30}', function (int $cantidad, NotificacionCuentaService $notificaciones) {
    $lote = now()->format('His');

    for ($i = 1; $i <= $cantidad; $i++) {
        $usuario = Usuario::create([
            'codigo' => "LOTE-{$lote}-{$i}",
            'nombres' => 'Demo',
            'apellidos' => "Lote {$i}",
            'correo' => "lote{$lote}.{$i}@campus.edu",
            'estado' => 'PENDIENTE',
        ]);
        $usuario->roles()->attach('ESTUDIANTE');

        $notificaciones->programarActivacion($usuario->id, $usuario->correo, $usuario->nombres);
    }

    $this->info("{$cantidad} usuarios PENDIENTES creados y sus activaciones programadas (cola: ".config('queue.default').').');

    if (config('queue.default') === 'sync') {
        $this->warn('Con QUEUE_CONNECTION=sync los correos salen sin límite. Usa redis y un worker para comprobar el tope por minuto.');
    }
})->purpose('Simula una carga CSV: crea N usuarios PENDIENTES y programa sus activaciones (para comprobar el límite por minuto)');
