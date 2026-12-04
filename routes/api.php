<?php

use App\Http\Controllers\Api\V1\CuentaCicloVidaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/cuenta')->group(function () {
    Route::get('/validar-token', [CuentaCicloVidaController::class, 'validarToken']);
    Route::post('/activar', [CuentaCicloVidaController::class, 'activar'])->middleware('throttle:10,1');
    Route::post('/recuperar', [CuentaCicloVidaController::class, 'recuperar'])->middleware('throttle:5,1');
    Route::post('/restablecer', [CuentaCicloVidaController::class, 'restablecer'])->middleware('throttle:10,1');
});
