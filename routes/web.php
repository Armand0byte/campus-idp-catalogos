<?php

use App\Http\Controllers\Api\V1\CatalogoController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Oidc\OidcController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/catalogos', [CatalogoController::class, 'vista']);



Route::get('/.well-known/openid-configuration', [OidcController::class, 'discovery']);
Route::get('/.well-known/jwks.json', [OidcController::class, 'jwks']);

Route::prefix('oidc')->group(function () {
    Route::get('authorize', [OidcController::class, 'authorizeEndpoint']);
    Route::post('token', [OidcController::class, 'token'])->middleware('throttle:60,1');
    Route::get('userinfo', [OidcController::class, 'userinfo'])->middleware('jwt');
    Route::get('login', [OidcController::class, 'loginForm'])->name('oidc.login');
    Route::post('login', [OidcController::class, 'loginSubmit'])->name('oidc.login.submit')->middleware('throttle:login');
    Route::get('logout', [OidcController::class, 'logout']);
});
