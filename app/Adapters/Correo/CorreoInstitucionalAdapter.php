<?php

namespace App\Adapters\Correo;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class CorreoInstitucionalAdapter implements NotificadorCorreoInterface
{
    public function enviar(
        string $destinatario,
        string $asunto,
        string $contenidoHtml,
        string $contenidoTexto = ''
    ): void {
        $cfg = config('notificaciones.api_institucional');

        if (blank($cfg['url'] ?? null)) {
            throw new RuntimeException('NOTIFICADOR_API_URL no está configurada.');
        }

        $cabeceras = ['Accept' => 'application/json'];

        if (filled($cfg['api_key'] ?? null)) {
            $cabeceras['X-API-Key'] = $cfg['api_key'];
        }

        $response = Http::timeout($cfg['timeout'])
            ->withHeaders($cabeceras)
            ->post($cfg['url'], [
                'para' => $destinatario,
                'asunto' => $asunto,
                'html' => $contenidoHtml,
                'texto' => $contenidoTexto ?: strip_tags($contenidoHtml),
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                "Error del servicio institucional de correo (HTTP {$response->status()})."
            );
        }
    }
}
