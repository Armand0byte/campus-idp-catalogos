<?php

namespace App\Adapters\Correo;

use Illuminate\Support\Facades\Mail;

class SmtpLocalAdapter implements NotificadorCorreoInterface
{
    public function enviar(
        string $destinatario,
        string $asunto,
        string $contenidoHtml,
        string $contenidoTexto = ''
    ): void {
        Mail::html($contenidoHtml, function ($message) use ($destinatario, $asunto) {
            $message->to($destinatario)->subject($asunto);
        });
    }
}
