<?php

namespace App\Mail\Notificacoes;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Comprovativo enviado ao cliente quando o pagamento da reserva é confirmado: fatura, equipamentos,
 * datas, totais e caução, com o botão para a página da fatura. Sai sempre (é transacional).
 */
class ComprovativoPagamentoMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $receipt  ComprovativoService::forReservation()
     */
    public function __construct(
        public string $name,
        public array $receipt,
        public string $invoiceUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pagamento confirmado · Reserva '.$this->receipt['reference'].' · '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notificacoes.comprovativo');
    }

    public static function money(float $value): string
    {
        return '€'.number_format($value, 2, ',', '.');
    }
}
