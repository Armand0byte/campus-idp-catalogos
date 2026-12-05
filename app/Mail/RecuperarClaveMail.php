<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Plantilla del correo de recuperación de contraseña.
 *
 * No se envía por sí sola: el job correspondiente la renderiza con `render()` y entrega el HTML
 * al adaptador de correo configurado (SMTP local o API institucional).
 */
class RecuperarClaveMail extends Mailable
{
    public string $enlaceRecuperacion;

    public function __construct(
        public Usuario $usuario,
        string $tokenPlano,
        public int $minutosVigencia = 30
    ) {
        $base = rtrim(config('notificaciones.frontend_url'), '/');
        $this->enlaceRecuperacion = "{$base}/restablecer?token={$tokenPlano}";
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Restablece tu contraseña - Campus IdP');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.recuperar-clave');
    }
}
