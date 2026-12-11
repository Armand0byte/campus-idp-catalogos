<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\CuentaCicloVidaController;
use App\Http\Controllers\Api\V1\ImportacionUsuariosController;
use App\Http\Controllers\Api\V1\IntegracionRegistroController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Controllers\Api\V1\DirectorioUsuariosController;
use App\Http\Middleware\AutorizarClienteIntegracion;
use App\Http\Middleware\AutorizarConsultaCatalogos;
use App\Models\ClienteIntegracion;
use Illuminate\Support\Facades\Route;

// --- Estudiante A: autenticación ---
Route::prefix('v1/auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1,refresh');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('throttle:30,1,logout');

    Route::middleware('jwt')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/sesiones', [AuthController::class, 'sesiones'])->middleware('throttle:60,1,sesiones');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->middleware('throttle:5,1,logout-all');
        Route::post('/cambiar-clave', [AuthController::class, 'cambiarClave'])->middleware('throttle:5,1,cambiar-clave');
    });
});

// --- Estudiante C: ciclo de la cuenta ---
Route::prefix('v1/cuenta')->group(function () {
    Route::get('/validar-token', [CuentaCicloVidaController::class, 'validarToken']);
    Route::post('/activar', [CuentaCicloVidaController::class, 'activar'])->middleware('throttle:10,1,activar');
    Route::post('/recuperar', [CuentaCicloVidaController::class, 'recuperar'])->middleware('throttle:5,1,recuperar');
    Route::post('/restablecer', [CuentaCicloVidaController::class, 'restablecer'])->middleware('throttle:10,1,restablecer');
});

// --- Estudiante B: gestión de usuarios (solo ADMIN, con el JWT de CU-01) ---
// Los ids inválidos llegan al servicio y responden 404 con el formato del contrato.
Route::prefix('v1/usuarios')->middleware(['jwt', 'rol:ADMIN', 'throttle:120,1,usuarios'])->group(function () {
    Route::get('/', [UsuarioController::class, 'listar']);
    Route::post('/', [UsuarioController::class, 'crear']);
    Route::get('/roles', [UsuarioController::class, 'roles']); // Antes de /{id}
    Route::get('/unidades', [UsuarioController::class, 'unidades']); // Antes de /{id}
    Route::post('/importaciones', [ImportacionUsuariosController::class, 'importar'])
        ->middleware('throttle:10,1,importaciones'); // Prefijo propio: no comparte contador con el límite del grupo
    Route::get('/{id}', [UsuarioController::class, 'mostrar']);
    Route::patch('/{id}/roles', [UsuarioController::class, 'actualizarRoles']);
    Route::post('/{id}/baja', [UsuarioController::class, 'darDeBaja']);
    Route::post('/{id}/activacion', [UsuarioController::class, 'reenviarActivacion'])
        ->middleware('throttle:20,1,reenvios'); // Cada reenvío manda un correo
});

// --- Estudiante B: integraciones con los sistemas del campus (llave X-API-Key de cada sistema, nunca sesión de usuario) ---
// El límite va antes que la llave para frenar también los intentos con llaves inválidas (por IP).
Route::prefix('v1/integraciones')->middleware('throttle:300,1,integraciones')->group(function () {
    // Directorio de solo lectura: listas de docentes, estudiantes, buzones... enlazadas por el id del IdP.
    Route::middleware(AutorizarClienteIntegracion::class.':'.ClienteIntegracion::PERMISO_DIRECTORIO)->group(function () {
        Route::get('/usuarios', [DirectorioUsuariosController::class, 'listar']);
        Route::get('/usuarios/{id}', [DirectorioUsuariosController::class, 'mostrar']);
    });

    // INT-01: Registro Académico da de alta estudiantes y docentes.
    Route::prefix('registro')
        ->middleware(['throttle:120,1,registro', AutorizarClienteIntegracion::class.':'.ClienteIntegracion::PERMISO_ALTA])
        ->group(function () {
            Route::post('/usuarios', [IntegracionRegistroController::class, 'alta']);
            Route::post('/estudiantes', [IntegracionRegistroController::class, 'alta'])->defaults('tipo', 'ESTUDIANTE');
        });
});

// --- Catálogos ---
Route::prefix('v1/catalogos')->middleware(AutorizarConsultaCatalogos::class)->group(function () {
    Route::get('/unidades', [CatalogoController::class, 'unidades']);
    Route::get('/carreras', [CatalogoController::class, 'carreras']);
    Route::get('/carreras/{id}/planes', [CatalogoController::class, 'planesDeCarrera'])->whereUuid('id');
    Route::get('/facultades', [CatalogoController::class, 'facultades']);
    Route::get('/escuelas', [CatalogoController::class, 'escuelas']);
    Route::get('/escuelas/{codigo}/plan', [CatalogoController::class, 'plan']);
    Route::get('/escuelas/{codigo}/materias', [CatalogoController::class, 'materias']);
});
