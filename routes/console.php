<?php

use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
use App\Services\NotificacionCuentaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => DB::table('oidc_authorization_codes')->where('expires_at', '<=', time())->delete())
    ->name('oidc:eliminar-codigos-expirados')->hourly()->onOneServer();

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
