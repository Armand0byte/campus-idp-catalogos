<?php

use App\Http\Controllers\Api\V1\CuentaCicloVidaController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\ImportacionUsuariosController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Middleware\AutorizarAdministradorIdp;
use App\Http\Middleware\AutorizarConsultaCatalogos;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/cuenta')->group(function () {
    Route::get('/validar-token', [CuentaCicloVidaController::class, 'validarToken']);
    Route::post('/activar', [CuentaCicloVidaController::class, 'activar'])->middleware('throttle:10,1');
    Route::post('/recuperar', [CuentaCicloVidaController::class, 'recuperar'])->middleware('throttle:5,1');
    Route::post('/restablecer', [CuentaCicloVidaController::class, 'restablecer'])->middleware('throttle:10,1');
});

// Gestión de usuarios (Estudiante B). Los ids inválidos llegan al servicio y responden 404 con el formato del contrato.
Route::prefix('v1/usuarios')->middleware([AutorizarAdministradorIdp::class, 'throttle:120,1'])->group(function () {
    Route::get('/', [UsuarioController::class, 'listar']);
    Route::post('/', [UsuarioController::class, 'crear']);
    Route::post('/importaciones', [ImportacionUsuariosController::class, 'importar'])
        ->middleware('throttle:10,1,importaciones'); // Prefijo propio: no comparte contador con el límite del grupo
    Route::get('/{id}', [UsuarioController::class, 'mostrar']);
    Route::patch('/{id}/roles', [UsuarioController::class, 'actualizarRoles']);
    Route::post('/{id}/baja', [UsuarioController::class, 'darDeBaja']);
});

Route::prefix('v1/catalogos')->middleware(AutorizarConsultaCatalogos::class)->group(function () {
    Route::get('/facultades', [CatalogoController::class, 'facultades']);
    Route::get('/escuelas', [CatalogoController::class, 'escuelas']);
    Route::get('/escuelas/{codigo}/plan', [CatalogoController::class, 'plan']);
    Route::get('/escuelas/{codigo}/materias', [CatalogoController::class, 'materias']);
});
