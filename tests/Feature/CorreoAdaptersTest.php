<?php

namespace Tests\Feature;

use App\Adapters\Correo\CorreoInstitucionalAdapter;
use App\Adapters\Correo\NotificadorCorreoInterface;
use App\Adapters\Correo\SmtpLocalAdapter;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class CorreoAdaptersTest extends TestCase
{
    private function configurarApiInstitucional(array $extra = []): void
    {
        config(['notificaciones.api_institucional' => array_merge([
            'url' => 'https://correo.campus.edu/api/v1/enviar',
            'api_key' => 'clave-secreta',
            'timeout' => 5,
        ], $extra)]);
    }

    public function test_el_driver_smtp_local_resuelve_su_adaptador(): void
    {
        config(['notificaciones.driver' => 'SMTP_LOCAL']);

        $this->assertInstanceOf(SmtpLocalAdapter::class, app(NotificadorCorreoInterface::class));
    }

    public function test_el_driver_api_institucional_resuelve_su_adaptador(): void
    {
        config(['notificaciones.driver' => 'API_INSTITUCIONAL']);

        $this->assertInstanceOf(CorreoInstitucionalAdapter::class, app(NotificadorCorreoInterface::class));
    }

    public function test_un_driver_desconocido_falla_en_lugar_de_usar_otro_en_silencio(): void
    {
        config(['notificaciones.driver' => 'API_INSTITUCIONAL ']);

        $this->expectException(InvalidArgumentException::class);

        app(NotificadorCorreoInterface::class);
    }

    public function test_la_api_institucional_recibe_el_correo_con_la_api_key(): void
    {
        $this->configurarApiInstitucional();
        Http::fake(['correo.campus.edu/*' => Http::response(['ok' => true], 200)]);

        (new CorreoInstitucionalAdapter())->enviar('ana@campus.edu', 'Asunto', '<p>Hola</p>');

        Http::assertSent(fn ($request) => $request->url() === 'https://correo.campus.edu/api/v1/enviar'
            && $request->hasHeader('X-API-Key', 'clave-secreta')
            && $request['para'] === 'ana@campus.edu'
            && $request['asunto'] === 'Asunto'
            && $request['html'] === '<p>Hola</p>'
            && $request['texto'] === 'Hola');
    }

    public function test_la_api_institucional_lanza_excepcion_si_responde_con_error(): void
    {
        $this->configurarApiInstitucional();
        Http::fake(['correo.campus.edu/*' => Http::response([], 500)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 500');

        (new CorreoInstitucionalAdapter())->enviar('ana@campus.edu', 'Asunto', '<p>Hola</p>');
    }

    public function test_la_api_institucional_exige_la_url_configurada(): void
    {
        $this->configurarApiInstitucional(['url' => null]);
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('NOTIFICADOR_API_URL');

        (new CorreoInstitucionalAdapter())->enviar('ana@campus.edu', 'Asunto', '<p>Hola</p>');
    }
}
