<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Plantilla del correo de activación.
 *
 * No se envía por sí sola: el job correspondiente la renderiza con `render()` y entrega el HTML
 * al adaptador de correo configurado (SMTP local o API institucional).
 */
class ActivarCuentaMail extends Mailable
{
    public string $enlaceActivacion;

    public function __construct(
        public Usuario $usuario,
        string $tokenPlano,
        public int $horasVigencia = 24
    ) {
        $base = rtrim(config('notificaciones.frontend_url'), '/');
        $this->enlaceActivacion = "{$base}/activar?token={$tokenPlano}";
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activa tu cuenta institucional - Campus IdP');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.activar-cuenta');
    }
}
