<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CuentaCicloVidaController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Middleware\AutorizarConsultaCatalogos;
use Illuminate\Support\Facades\Route;

// --- Estudiante A: autenticación ---
Route::prefix('v1/auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('throttle:30,1');

    Route::middleware('jwt')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/cambiar-clave', [AuthController::class, 'cambiarClave'])->middleware('throttle:5,1');
    });
});

// --- Estudiante C: ciclo de la cuenta ---
Route::prefix('v1/cuenta')->group(function () {
    Route::get('/validar-token', [CuentaCicloVidaController::class, 'validarToken']);
    Route::post('/activar', [CuentaCicloVidaController::class, 'activar'])->middleware('throttle:10,1');
    Route::post('/recuperar', [CuentaCicloVidaController::class, 'recuperar'])->middleware('throttle:5,1');
    Route::post('/restablecer', [CuentaCicloVidaController::class, 'restablecer'])->middleware('throttle:10,1');
});

// --- Catálogos ---
Route::prefix('v1/catalogos')->middleware(AutorizarConsultaCatalogos::class)->group(function () {
    Route::get('/facultades', [CatalogoController::class, 'facultades']);
    Route::get('/escuelas', [CatalogoController::class, 'escuelas']);
    Route::get('/escuelas/{codigo}/plan', [CatalogoController::class, 'plan']);
    Route::get('/escuelas/{codigo}/materias', [CatalogoController::class, 'materias']);
});