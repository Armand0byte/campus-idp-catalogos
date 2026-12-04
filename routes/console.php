<?php

use App\Models\Usuario;
use App\Services\CuentaCicloVidaService;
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
            'rol' => 'ESTUDIANTE',
            'estado' => 'PENDIENTE',
        ]
    );

    $service->emitirActivacion($usuario);
    $this->info('Correo de activación enviado a la cola ('.config('queue.default')."), destinatario: {$usuario->correo}.");
})->purpose('Crea un usuario demo PENDIENTE y emite su correo de activación');
