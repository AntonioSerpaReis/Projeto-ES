<?php

namespace App\Listeners\Notificacoes;

use App\Events\Logistica\DeliveryCompleted;
use App\Events\Pagamentos\DepositHoldLost;
use App\Events\Pagamentos\PaymentFailed;
use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Reservas\ReservationExpired;
use App\Models\Delivery;
use App\Models\Reservation;
use App\Services\Logistica\StaffActivityQueryService;
use App\Services\Notificacoes\NotificacaoService;
use App\Services\Reservas\ReservaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;

/**
 * "Alertar Utilizador" (diagrama de arquitetura): consome os eventos das reservas, dos pagamentos e das
 * entregas e cria as notificações in-app do cliente e do Staff atribuído.
 *
 * Corre na fila (efeito assíncrono): uma falha aqui nunca desfaz o pagamento nem o cancelamento.
 * Os dados de outros domínios vêm dos Services deles (ReservaService, StaffActivityQueryService).
 * Na Fase 6 passa a ler os mesmos eventos do RabbitMQ.
 */
class AlertarUtilizador implements ShouldQueue
{
    public function __construct(
        private readonly NotificacaoService $notificacoes,
        private readonly ReservaService $reservas,
        private readonly StaffActivityQueryService $logistica,
    ) {}

    /** Pagamento recebido: avisa o cliente e o Staff que fica com a entrega/recolha. */
    public function handleReservationConfirmed(ReservationConfirmed $event): void
    {
        $reservation = $this->reservas->find($event->reservation->id);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $period = $this->period($reservation);

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reservation',
            "Reserva {$ref} confirmada",
            'Pagamento recebido. A tua reserva'.($period !== '' ? " de {$period}" : '').' está confirmada.',
            $reservation->id,
        );

        foreach ($this->logistica->assignedStopsForReservation($reservation->id) as $stop) {
            $isCollection = $stop['type'] === Delivery::TYPE_COLLECTION;
            $details = array_filter([
                ($isCollection ? 'Recolha ' : 'Entrega ').$ref,
                $this->dateTime($stop['scheduled_at']),
                $stop['city'],
            ]);

            $this->notificacoes->notify(
                $stop['staff_id'],
                $isCollection ? 'pickup' : 'delivery',
                $isCollection ? 'Nova recolha atribuída' : 'Nova entrega atribuída',
                implode(' · ', $details).'. Criada após confirmação do pagamento.',
                $reservation->id,
            );
        }
    }

    public function handleReservationCancelled(ReservationCancelled $event): void
    {
        $reservation = $event->reservation;
        $ref = ReservaService::reference($reservation->id);

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reservation',
            "Reserva {$ref} cancelada",
            'A reserva foi cancelada. Se já tinhas pago, o reembolso está em processamento.',
            $reservation->id,
        );
    }

    public function handleReservationExpired(ReservationExpired $event): void
    {
        $reservation = $event->reservation;
        $ref = ReservaService::reference($reservation->id);

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reservation',
            "Reserva {$ref} expirada",
            'O pagamento não foi concluído a tempo e a reserva foi cancelada. Podes voltar a reservar no catálogo.',
            $reservation->id,
        );
    }

    public function handlePaymentFailed(PaymentFailed $event): void
    {
        $reservation = $this->reservas->find($event->reservationId);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reservation',
            'Pagamento não concluído',
            "O pagamento da reserva {$ref} não foi concluído. Tenta novamente antes de o bloqueio de 15 minutos terminar.",
            $reservation->id,
        );
    }

    public function handleDepositHoldLost(DepositHoldLost $event): void
    {
        $reservation = $this->reservas->find($event->reservationId);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $amount = number_format($event->amount, 2, ',', '.');

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'deposit',
            'Caução não cativada',
            "Não foi possível cativar a caução de €{$amount} da reserva {$ref} no cartão. Contacta-nos para regularizar antes do início do aluguer.",
            $reservation->id,
        );
    }

    /** Entrega feita no local ou equipamento recolhido: avisa o cliente. */
    public function handleDeliveryCompleted(DeliveryCompleted $event): void
    {
        $reservation = $this->reservas->find((int) $event->delivery->reservations_id);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $isCollection = $event->delivery->type === Delivery::TYPE_COLLECTION;

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reservation',
            $isCollection ? 'Equipamento recolhido' : 'Equipamento entregue',
            $isCollection
                ? "Recolhemos o equipamento da reserva {$ref}. A caução é acertada depois da verificação no armazém."
                : "O equipamento da reserva {$ref} foi entregue no local. Bom evento!",
            $reservation->id,
        );
    }

    /** "12 a 15 dez", "30 dez a 2 jan" ou "12 dez" (datas dos itens da reserva). */
    private function period(Reservation $reservation): string
    {
        $start = $reservation->items->map(fn ($i) => $i->start_date)->filter()->min();
        $end = $reservation->items->map(fn ($i) => $i->end_date)->filter()->max();

        if ($start === null || $end === null) {
            return '';
        }

        $start = Carbon::parse($start)->locale('pt_PT');
        $end = Carbon::parse($end)->locale('pt_PT');

        if ($start->isSameDay($end)) {
            return $start->translatedFormat('j M');
        }

        return $start->isSameMonth($end)
            ? $start->format('j').' a '.$end->translatedFormat('j M')
            : $start->translatedFormat('j M').' a '.$end->translatedFormat('j M');
    }

    private function dateTime(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone((string) config('app.display_timezone'))->locale('pt_PT')->translatedFormat('j M, H:i');
    }
}
