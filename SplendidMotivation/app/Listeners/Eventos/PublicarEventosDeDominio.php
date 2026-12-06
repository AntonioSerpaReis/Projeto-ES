<?php

namespace App\Listeners\Eventos;

use App\Events\Logistica\DeliveryCompleted;
use App\Events\Logistica\DeliveryProblemReported;
use App\Events\Pagamentos\DepositHoldLost;
use App\Events\Pagamentos\PaymentConfirmed;
use App\Events\Pagamentos\PaymentFailed;
use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Reservas\ReservationCreated;
use App\Events\Reservas\ReservationExpired;
use App\Events\Utilizadores\UserRegistered;
use App\Jobs\Eventos\PublicarEvento;
use App\Support\Eventos\DomainEvent;

/**
 * Publica no RabbitMQ (exchange topic `splendid.events`) os eventos de domínio da aplicação, com a
 * routing key = tipo (`reservation.confirmed`, `payment.failed`, ...). Os eventos do Laravel são
 * despachados depois do commit; aqui fixa-se o `id` e o `occurred_at` e a publicação segue pela fila.
 *
 * Os dados levam só identificadores e valores: nada de moradas, emails ou comentários do cliente.
 */
class PublicarEventosDeDominio
{
    public function handleReservationCreated(ReservationCreated $event): void
    {
        $this->publish('reservation.created', $this->reservation($event->reservation->id, $event->reservation->user_id));
    }

    public function handleReservationConfirmed(ReservationConfirmed $event): void
    {
        $this->publish('reservation.confirmed', $this->reservation($event->reservation->id, $event->reservation->user_id));
    }

    public function handleReservationCancelled(ReservationCancelled $event): void
    {
        $this->publish('reservation.cancelled', $this->reservation($event->reservation->id, $event->reservation->user_id) + [
            'reason' => $event->reason,
        ]);
    }

    public function handleReservationExpired(ReservationExpired $event): void
    {
        $this->publish('reservation.expired', $this->reservation($event->reservation->id, $event->reservation->user_id));
    }

    public function handlePaymentConfirmed(PaymentConfirmed $event): void
    {
        $this->publish('payment.confirmed', [
            'reservation_id' => $event->reservationId,
            'payment_method' => $event->paymentMethod,
            'amount' => $event->amount,
            'payment_ids' => $event->paymentIds,
        ]);
    }

    public function handlePaymentFailed(PaymentFailed $event): void
    {
        $this->publish('payment.failed', [
            'reservation_id' => $event->reservationId,
            'payment_method' => $event->paymentMethod,
            'reason' => $event->reason,
        ]);
    }

    public function handleDepositHoldLost(DepositHoldLost $event): void
    {
        $this->publish('payment.deposit_failed', [
            'reservation_id' => $event->reservationId,
            'amount' => $event->amount,
            'reason' => $event->reason,
        ]);
    }

    public function handleDeliveryCompleted(DeliveryCompleted $event): void
    {
        $this->publish('delivery.completed', [
            'delivery_id' => $event->delivery->id,
            'reservation_id' => (int) $event->delivery->reservations_id,
            'type' => (string) $event->delivery->type,
        ]);
    }

    public function handleDeliveryProblemReported(DeliveryProblemReported $event): void
    {
        $this->publish('delivery.problem', [
            'delivery_id' => $event->delivery->id,
            'reservation_id' => (int) $event->delivery->reservations_id,
            'type' => (string) $event->delivery->type,
        ]);
    }

    public function handleUserRegistered(UserRegistered $event): void
    {
        $this->publish('user.registered', [
            'user_id' => $event->user->id,
            'role' => (string) $event->user->role,
        ]);
    }

    /** @return array{reservation_id: int, user_id: int} */
    private function reservation(int $id, int|string|null $userId): array
    {
        return ['reservation_id' => $id, 'user_id' => (int) $userId];
    }

    /** @param  array<string, mixed>  $data */
    private function publish(string $type, array $data): void
    {
        PublicarEvento::dispatch(DomainEvent::make($type, $data)->toArray());
    }
}
