<?php

use App\Http\Controllers\Api\V1\CatalogoController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Oidc\OidcController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/catalogos', [CatalogoController::class, 'vista']);



$stateless = [StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class];
Route::get('/ready', function () {
    try {
        \Illuminate\Support\Facades\DB::select('select 1');
        \Illuminate\Support\Facades\Redis::connection()->ping();
    } catch (Throwable) {
        return response()->json(['status' => 'unavailable'], 503);
    }
    return response()->json(['status' => 'ready']);
})->withoutMiddleware($stateless);
Route::get('/.well-known/openid-configuration', [OidcController::class, 'discovery'])->withoutMiddleware($stateless);
Route::get('/.well-known/jwks.json', [OidcController::class, 'jwks'])->withoutMiddleware($stateless);

Route::prefix('oidc')->group(function () use ($stateless) {
    Route::get('authorize', [OidcController::class, 'authorizeEndpoint'])->middleware('throttle:60,1,oidc-authorize')->block();
    Route::post('token', [OidcController::class, 'token'])->middleware('throttle:60,1,oidc-token')
        ->withoutMiddleware($stateless);
    Route::match(['GET', 'POST'], 'userinfo', [OidcController::class, 'userinfo'])->middleware(['jwt', 'throttle:120,1,oidc-userinfo'])
        ->withoutMiddleware($stateless);
    Route::get('login', [OidcController::class, 'loginForm'])->name('oidc.login');
    Route::post('login', [OidcController::class, 'loginSubmit'])->name('oidc.login.submit')->middleware('throttle:login')->block();
    Route::get('logout', [OidcController::class, 'logoutForm']);
    Route::post('logout', [OidcController::class, 'logout'])->name('oidc.logout.submit')->block();
});
