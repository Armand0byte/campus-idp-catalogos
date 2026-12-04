<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RecuperarClaveMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    public string $enlaceRecuperacion;

    public function __construct(
        public Usuario $usuario,
        string $tokenPlano,
        public int $minutosVigencia = 30
    ) {
        $base = rtrim(config('notificaciones.frontend_url'), '/');
        $this->enlaceRecuperacion = "{$base}/restablecer?token={$tokenPlano}";
        $this->onQueue('emails');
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
