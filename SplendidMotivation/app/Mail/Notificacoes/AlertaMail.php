<?php

namespace App\Mail\Notificacoes;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email que acompanha uma notificação in-app (reserva confirmada, cancelada, caução, entrega...).
 * Em local vai para o Mailpit; em produção pelo Amazon SES (MAIL_MAILER=ses).
 */
class AlertaMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $name,
        public string $heading,
        public string $body,
        public string $actionLabel,
        public string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading.' · '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notificacoes.alerta');
    }
}
