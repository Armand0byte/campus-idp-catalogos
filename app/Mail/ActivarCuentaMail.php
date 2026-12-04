<?php

namespace App\Mail;

use App\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ActivarCuentaMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    public string $enlaceActivacion;

    public function __construct(
        public Usuario $usuario,
        string $tokenPlano,
        public int $horasVigencia = 24
    ) {
        $base = rtrim(config('notificaciones.frontend_url'), '/');
        $this->enlaceActivacion = "{$base}/activar?token={$tokenPlano}";
        $this->onQueue('emails');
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
