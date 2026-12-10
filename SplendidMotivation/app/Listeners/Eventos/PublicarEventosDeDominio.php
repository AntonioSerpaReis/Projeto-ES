<?php

namespace App\Listeners\Eventos;

use App\Events\Equipamentos\MaintenanceCompleted;
use App\Events\Logistica\DeliveryCompleted;
use App\Events\Logistica\DeliveryProblemReported;
use App\Events\Logistica\DeliveryStarted;
use App\Events\Logistica\EquipmentDamaged;
use App\Events\Pagamentos\DebtPaid;
use App\Events\Pagamentos\DepositHoldLost;
use App\Events\Pagamentos\DepositSettled;
use App\Events\Pagamentos\PaymentConfirmed;
use App\Events\Pagamentos\PaymentFailed;
use App\Events\Pagamentos\SettlementDecided;
use App\Events\Pagamentos\SettlementDisputed;
use App\Events\Pagamentos\SettlementProposed;
use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationCompleted;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Reservas\ReservationCreated;
use App\Events\Reservas\ReservationExpired;
use App\Events\Reservas\ReservationPickedUp;
use App\Events\Utilizadores\UserRegistered;
use App\Jobs\Eventos\PublicarEvento;
use App\Models\DepositSettlement;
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

    public function handleReservationPickedUp(ReservationPickedUp $event): void
    {
        $this->publish('reservation.picked_up', $this->reservation($event->reservation->id, $event->reservation->user_id) + [
            'staff_id' => $event->staffId,
        ]);
    }

    public function handleReservationCompleted(ReservationCompleted $event): void
    {
        $this->publish('reservation.completed', $this->reservation($event->reservation->id, $event->reservation->user_id) + [
            'devolution_id' => $event->settlement['devolution_id'],
            'late_fee' => $event->settlement['late_fee'],
            'late_fee_suggested' => $event->settlement['late_fee_suggested'] ?? null,
            'damage_fee' => $event->settlement['damage_fee'],
            'deposit_retained_amount' => $event->settlement['deposit_retained_amount'],
            'amount_due' => $event->settlement['amount_due'],
            'staff_id' => $event->settlement['staff_id'] ?? null,
        ]);
    }

    public function handleEquipmentDamaged(EquipmentDamaged $event): void
    {
        $this->publish('equipment.damaged', [
            'reservation_id' => $event->reservationId,
            'devolution_item_id' => $event->devolutionItemId,
            'equipment_id' => $event->equipmentId,
            'quantity' => $event->quantity,
            'severity' => $event->severity,
            'maintenance_id' => $event->maintenanceId,
        ]);
    }

    public function handleMaintenanceCompleted(MaintenanceCompleted $event): void
    {
        $this->publish('equipment.maintenance_completed', [
            'maintenance_id' => $event->maintenanceId,
            'equipment_id' => $event->equipmentId,
            'opened_by' => $event->openedBy,
            'completed_by' => $event->completedBy,
        ]);
    }

    public function handleDepositSettled(DepositSettled $event): void
    {
        $this->publish('payment.deposit_settled', [
            'reservation_id' => $event->reservationId,
            'user_id' => $event->userId,
            'payment_method' => $event->paymentMethod,
            'deposit' => $event->deposit,
            'charged' => $event->charged,
            'returned' => $event->returned,
            'outstanding' => $event->outstanding,
        ]);
    }

    public function handleSettlementProposed(SettlementProposed $event): void
    {
        $this->publish('payment.settlement_proposed', $this->settlement($event->settlement));
    }

    public function handleSettlementDisputed(SettlementDisputed $event): void
    {
        // Sem o motivo escrito pelo cliente (fica só na Pagamentos API).
        $this->publish('payment.settlement_disputed', $this->settlement($event->settlement));
    }

    public function handleSettlementDecided(SettlementDecided $event): void
    {
        $this->publish('payment.settlement_decided', $this->settlement($event->settlement));
    }

    public function handleDebtPaid(DebtPaid $event): void
    {
        $this->publish('payment.debt_paid', $this->settlement($event->settlement));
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

    public function handleDeliveryStarted(DeliveryStarted $event): void
    {
        $this->publish('delivery.started', [
            'delivery_id' => $event->delivery->id,
            'reservation_id' => (int) $event->delivery->reservations_id,
            'type' => (string) $event->delivery->type,
            'staff_id' => $event->delivery->staff_id === null ? null : (int) $event->delivery->staff_id,
            'city' => (string) $event->delivery->city,
            'scheduled_at' => $event->delivery->scheduled_at?->toIso8601String(),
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

    /** @return array<string, mixed> */
    private function settlement(DepositSettlement $s): array
    {
        return $this->reservation((int) $s->reservations_id, $s->user_id) + [
            'status' => (string) $s->status,
            'deposit' => (float) $s->deposit,
            'late_fee' => (float) $s->late_fee,
            'damage_fee' => (float) $s->damage_fee,
            'amount_due' => $s->amountDue(),
            'outstanding' => (float) $s->outstanding,
            'contest_deadline' => $s->contest_deadline?->toIso8601String(),
        ];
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
