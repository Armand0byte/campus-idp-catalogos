<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\ThrottleRequestsException;
use App\Exceptions\AuthException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Predis\PredisException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

ini_set('zend.exception_ignore_args', '1');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'jwt' => \App\Http\Middleware\AutenticarJwt::class,
            'rol' => \App\Http\Middleware\RequiereRol::class,
        ]);
        $middleware->trustProxies(at: '*');                       // Nginx termina TLS (afinar en producción)
        $middleware->validateCsrfTokens(except: ['oidc/token']);  // endpoint servidor-a-servidor
        $middleware->trimStrings(except: [fn (Request $request) => $request->is('oidc/*')]);
        $middleware->convertEmptyStringsToNull(except: [fn (Request $request) => $request->is('oidc/*')]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
        $exceptions->dontFlash(['code', 'code_verifier', 'client_secret']);

        $dependencyUnavailable = static function (Throwable $error): bool {
            if ($error instanceof PredisException || $error instanceof \RedisException || $error instanceof LockTimeoutException) {
                return true;
            }
            if ($error instanceof \PDOException) {
                $state = (string) ($error->errorInfo[0] ?? $error->getCode());
                return str_starts_with($state, '08') || in_array($state, ['57P01', '57P02', '57P03', '53300'], true)
                    // pdo_pgsql can expose only the libpq driver code for connect failures.
                    || preg_match('/SQLSTATE\[(?:08[A-Z0-9]{3}|57P0[123]|53300)\]/', $error->getMessage()) === 1;
            }
            return false;
        };

        // No registrar excepciones de dependencias con consultas o datos de conexión adjuntos.
        $exceptions->dontReportWhen($dependencyUnavailable);
        $exceptions->dontReport(AuthException::class);
        $exceptions->render(function (Throwable $error, Request $request) use ($dependencyUnavailable) {
            $oidc = $request->is('oidc/*', '.well-known/*');
            if (! $oidc && ! $request->is('api/*')) {
                return null;
            }
            $headers = ['Cache-Control' => 'no-store'];
            if ($dependencyUnavailable($error)) {
                $status = 503;
                $code = $oidc ? 'temporarily_unavailable' : 'ERR_SERVICIO_NO_DISPONIBLE';
                $message = 'Servicio temporalmente no disponible.';
            } elseif ($error instanceof ThrottleRequestsException
                || ($error instanceof HttpExceptionInterface && $error->getStatusCode() === 429)) {
                $status = 429;
                $code = $oidc ? 'temporarily_unavailable' : 'ERR_LIMITE_PETICIONES';
                $message = 'Demasiadas peticiones. Intenta de nuevo más tarde.';
                $headers += $error->getHeaders();
            } else {
                return null;
            }
            $body = $oidc ? ['error' => $code, 'error_description' => $message]
                : ['error_code' => $code, 'mensaje' => $message, 'detalle' => (object) []];

            return response()->json($body, $status, $headers);
        });
    })->create();
