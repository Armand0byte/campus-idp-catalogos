<?php

namespace App\Adapters\Correo;

interface NotificadorCorreoInterface
{
    public function enviar(
        string $destinatario,
        string $asunto,
        string $contenidoHtml,
        string $contenidoTexto = ''
    ): void;
}
