<?php

namespace App\Providers;

use App\Adapters\Correo\CorreoInstitucionalAdapter;
use App\Adapters\Correo\NotificadorCorreoInterface;
use App\Adapters\Correo\SmtpLocalAdapter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Un mismo contrato de envío con dos destinos: SMTP local (Mailpit, etc.) o la API institucional.
        $this->app->bind(NotificadorCorreoInterface::class, function () {
            $driver = config('notificaciones.driver');

            return match ($driver) {
                'SMTP_LOCAL' => new SmtpLocalAdapter(),
                'API_INSTITUCIONAL' => new CorreoInstitucionalAdapter(),
                default => throw new InvalidArgumentException(
                    "NOTIFICADOR_CORREO_DRIVER inválido: [{$driver}]. Usa SMTP_LOCAL o API_INSTITUCIONAL."
                ),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tope global de correos de activación por minuto (cargas CSV masivas).
        // Lo aplica EnviarCorreoActivacionJob y solo rige con QUEUE_CONNECTION=redis.
        RateLimiter::for('correos-activacion', fn () => Limit::perMinute(
            (int) config('notificaciones.limite_activaciones_por_minuto')
        ));

         RateLimiter::for('login', function ($request) {
        return Limit::perMinute(5)->by(
            $request->ip()
        );
    });
    }
}
