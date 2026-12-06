<?php

use App\Http\Controllers\Api\V1\CuentaCicloVidaController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Middleware\AutorizarConsultaCatalogos;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/cuenta')->group(function () {
    Route::get('/validar-token', [CuentaCicloVidaController::class, 'validarToken']);
    Route::post('/activar', [CuentaCicloVidaController::class, 'activar'])->middleware('throttle:10,1');
    Route::post('/recuperar', [CuentaCicloVidaController::class, 'recuperar'])->middleware('throttle:5,1');
    Route::post('/restablecer', [CuentaCicloVidaController::class, 'restablecer'])->middleware('throttle:10,1');
});

Route::prefix('v1/catalogos')->middleware(AutorizarConsultaCatalogos::class)->group(function () {
    Route::get('/facultades', [CatalogoController::class, 'facultades']);
    Route::get('/escuelas', [CatalogoController::class, 'escuelas']);
    Route::get('/escuelas/{codigo}/plan', [CatalogoController::class, 'plan']);
    Route::get('/escuelas/{codigo}/materias', [CatalogoController::class, 'materias']);
});
