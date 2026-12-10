<?php

namespace App\Listeners\Notificacoes;

use App\Contracts\EventHandler;
use App\Mail\Notificacoes\ComprovativoPagamentoMail;
use App\Models\Delivery;
use App\Models\Reservation;
use App\Services\Equipamentos\EquipmentLookupService;
use App\Services\Logistica\StaffActivityQueryService;
use App\Services\Notificacoes\NotificacaoService;
use App\Services\Pagamentos\ComprovativoService;
use App\Services\Reservas\ReservaService;
use App\Services\Utilizadores\ProfileService;
use App\Support\Eventos\DomainEvent;
use Illuminate\Support\Carbon;

/**
 * "Alertar Utilizador" (diagrama de arquitetura): consumidor da fila `notificacoes.alertar` do RabbitMQ,
 * ligada a todos os eventos (`#`, config/rabbitmq.php); ignora os que não geram aviso.
 * Cria as notificações (ficam todas na página de notificações) e envia o email e o SMS de cada caso:
 *
 * - reserva confirmada (pagamento recebido): cliente → comprovativo por email; Staff e Admin → email
 *   "Nova reserva" (quem já tem a entrega/recolha atribuída recebe esse aviso em vez deste);
 * - véspera do início: cliente → SMS; último dia: cliente → SMS, Staff e Admin → email "Devolução a vencer";
 * - véspera das entregas (18h): cada colaborador → email com as entregas e recolhas de amanhã;
 * - cancelada, expirada, pagamento falhado, caução não cativada, entrega/recolha feita: cliente;
 * - levantamento no armazém e devolução registados: cliente; acerto da caução: proposta com o prazo para
 *   contestar e acerto feito → cliente; danos para aprovar, contestação, valor em dívida e dívida paga →
 *   Admin; decisão sobre a contestação → cliente;
 * - manutenção concluída: quem a abriu (se foi outra pessoa a concluir).
 *
 * Recebe cada evento uma só vez (ProcessarEvento + processed_events). Os dados de outros domínios vêm
 * dos Services deles (ReservaService, ComprovativoService, StaffActivityQueryService, ProfileService).
 */
class AlertarUtilizador implements EventHandler
{
    public function __construct(
        private readonly NotificacaoService $notificacoes,
        private readonly ReservaService $reservas,
        private readonly StaffActivityQueryService $logistica,
        private readonly ComprovativoService $comprovativos,
        private readonly ProfileService $perfis,
        private readonly EquipmentLookupService $equipamentos,
    ) {}

    public function consume(DomainEvent $event): void
    {
        match ($event->type) {
            'reservation.confirmed' => $this->reservationConfirmed($event),
            'reservation.cancelled' => $this->reservationCancelled($event),
            'reservation.expired' => $this->reservationExpired($event),
            'payment.failed' => $this->paymentFailed($event),
            'payment.deposit_failed' => $this->depositFailed($event),
            'delivery.started' => $this->deliveryStarted($event),
            'delivery.completed' => $this->deliveryCompleted($event),
            'reservation.picked_up' => $this->reservationPickedUp($event),
            'reservation.completed' => $this->reservationCompleted($event),
            'payment.deposit_settled' => $this->depositSettled($event),
            'payment.settlement_proposed' => $this->settlementProposed($event),
            'payment.settlement_disputed' => $this->settlementDisputed($event),
            'payment.settlement_decided' => $this->settlementDecided($event),
            'payment.debt_paid' => $this->debtPaid($event),
            'equipment.maintenance_completed' => $this->maintenanceCompleted($event),
            'schedule.reservation_starting' => $this->reservationStarting($event),
            'schedule.reservation_ending' => $this->reservationEnding($event),
            'schedule.deliveries_tomorrow' => $this->deliveriesTomorrow($event),
            default => null, // reservation.created, payment.confirmed, delivery.problem, equipment.damaged, user.*, notification.created: sem aviso
        };
    }

    /** Pagamento recebido: comprovativo ao cliente, aviso ao Staff atribuído e à restante equipa. */
    private function reservationConfirmed(DomainEvent $event): void
    {
        $reservation = $this->reservation($event);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $period = $this->period($reservation);
        $receipt = $this->comprovativos->forReservation($reservation->id);
        $client = $this->perfis->contactFor((int) $reservation->user_id);
        $clientName = $this->clientName($reservation->id, (int) $reservation->user_id);

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reservation',
            "Reserva {$ref} confirmada",
            'Pagamento recebido. A tua reserva'.($period !== '' ? " de {$period}" : '').' está confirmada.',
            $reservation->id,
            mail: $receipt !== null && $client !== null
                ? new ComprovativoPagamentoMail($client['name'], $receipt, route('reservas.fatura', $reservation->id))
                : null,
        );

        $assigned = [];
        foreach ($this->logistica->assignedStopsForReservation($reservation->id) as $stop) {
            $isCollection = $stop['type'] === Delivery::TYPE_COLLECTION;
            $assigned[] = $stop['staff_id'];
            $details = array_filter([
                ($isCollection ? 'Recolha ' : 'Entrega ').$ref,
                $clientName,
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

        $details = array_filter([
            "Reserva {$ref}",
            $clientName,
            $period,
            $this->stopsSummary($reservation->id),
        ]);

        foreach (array_diff($this->perfis->teamMemberIds(), $assigned) as $memberId) {
            $this->notificacoes->notify(
                $memberId,
                'reservation',
                'Nova reserva',
                implode(' · ', $details).'. Pagamento confirmado.',
                $reservation->id,
            );
        }
    }

    private function reservationCancelled(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $this->notificacoes->notify(
            $userId,
            'reservation',
            'Reserva '.ReservaService::reference($reservationId).' cancelada',
            'A reserva foi cancelada. Se já tinhas pago, o reembolso está em processamento.',
            $reservationId,
        );
    }

    private function reservationExpired(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $this->notificacoes->notify(
            $userId,
            'reservation',
            'Reserva '.ReservaService::reference($reservationId).' expirada',
            'O pagamento não foi concluído a tempo e a reserva foi cancelada. Podes voltar a reservar no catálogo.',
            $reservationId,
        );
    }

    private function paymentFailed(DomainEvent $event): void
    {
        $reservation = $this->reservation($event);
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

    private function depositFailed(DomainEvent $event): void
    {
        $reservation = $this->reservation($event);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $amount = number_format((float) ($event->data['amount'] ?? 0), 2, ',', '.');

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'deposit',
            'Caução não cativada',
            "Não foi possível cativar a caução de €{$amount} da reserva {$ref} no cartão. Contacta-nos para regularizar antes do início do aluguer.",
            $reservation->id,
        );
    }

    /** O colaborador saiu para uma entrega ou recolha: avisa o resto da equipa (Staff e Admin). */
    private function deliveryStarted(DomainEvent $event): void
    {
        $reservation = $this->reservation($event);
        if ($reservation === null) {
            return;
        }

        $isCollection = $event->string('type') === Delivery::TYPE_COLLECTION;
        $at = $event->string('scheduled_at');

        $this->notifyTeam(
            $event->int('staff_id'),
            $isCollection ? 'pickup' : 'delivery',
            $isCollection ? 'Recolha iniciada' : 'Entrega iniciada',
            array_filter([
                ($isCollection ? 'Recolha ' : 'Entrega ').ReservaService::reference($reservation->id),
                $this->clientName($reservation->id, (int) $reservation->user_id),
                $event->string('city'),
                $at !== null ? 'marcada para '.$this->dateTime(Carbon::parse($at)) : null,
            ]),
            $reservation->id,
        );
    }

    /** Entrega feita no local ou equipamento recolhido: avisa o cliente. */
    private function deliveryCompleted(DomainEvent $event): void
    {
        $reservation = $this->reservation($event);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $isCollection = $event->string('type') === Delivery::TYPE_COLLECTION;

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

    /** Levantamento no armazém registado: avisa o cliente até quando devolve e a equipa de que foi feito. */
    private function reservationPickedUp(DomainEvent $event): void
    {
        $reservation = $this->reservation($event);
        if ($reservation === null) {
            return;
        }

        $end = $reservation->items->map(fn ($i) => $i->end_date)->filter()->max();

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'pickup',
            'Equipamento levantado',
            'Levantaste o equipamento da reserva '.ReservaService::reference($reservation->id).'.'
                .($end !== null ? ' Devolve-o no armazém até '.$this->day(Carbon::parse($end)->toDateString()).'.' : ''),
            $reservation->id,
        );

        $this->notifyTeam(
            $event->int('staff_id'),
            'reservation',
            'Levantamento registado',
            array_filter([
                'Reserva '.ReservaService::reference($reservation->id),
                $this->clientName($reservation->id, (int) $reservation->user_id),
                $end !== null ? 'devolve até '.$this->day(Carbon::parse($end)->toDateString()) : null,
            ]),
            $reservation->id,
        );
    }

    /** Devolução registada no armazém: a reserva terminou e a caução está a ser acertada (cliente e equipa). */
    private function reservationCompleted(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $this->notificacoes->notify(
            $userId,
            'reservation',
            'Reserva '.ReservaService::reference($reservationId).' concluída',
            'Recebemos e verificámos o equipamento. Obrigado! O acerto da caução está em processamento.',
            $reservationId,
        );

        $late = (float) ($event->data['late_fee'] ?? 0);
        $damage = (float) ($event->data['damage_fee'] ?? 0);

        $this->notifyTeam(
            $event->int('staff_id'),
            'deposit',
            'Devolução registada',
            array_filter([
                'Reserva '.ReservaService::reference($reservationId),
                $this->clientName($reservationId, $userId),
                $late > 0 ? 'atraso '.self::euro($late) : null,
                $damage > 0 ? 'danos '.self::euro($damage) : null,
                $late <= 0 && $damage <= 0 ? 'sem atraso nem danos' : null,
            ]),
            $reservationId,
        );
    }

    /**
     * Aviso a toda a equipa (Staff e Admin) de uma operação feita por um colaborador, menos a ele próprio
     * (sem email):
     * "Reserva #0042 · João Silva · … · por Pedro Costa."
     *
     * @param  array<int, string>  $details
     */
    private function notifyTeam(?int $actorId, string $type, string $title, array $details, ?int $reservationId): void
    {
        $actor = $actorId === null ? null : ($this->perfis->namesFor([$actorId])[$actorId] ?? null);
        $message = implode(' · ', $details).($actor !== null ? " · por {$actor}" : '').'.';

        foreach (array_diff($this->perfis->teamMemberIds(), $actorId === null ? [] : [$actorId]) as $memberId) {
            // Só na página e no sino (tempo real): um email por cada operação do armazém seria demais.
            $this->notificacoes->notify($memberId, $type, $title, $message, $reservationId, email: false);
        }
    }

    /** Acerto da caução: o cliente sabe quanto foi devolvido e cobrado; o Admin sabe do que ficou em dívida. */
    private function depositSettled(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $ref = ReservaService::reference($reservationId);
        $charged = (float) ($event->data['charged'] ?? 0);
        $returned = (float) ($event->data['returned'] ?? 0);
        $outstanding = (float) ($event->data['outstanding'] ?? 0);
        $card = ($event->data['payment_method'] ?? null) === 'credit_card';

        $parts = array_filter([
            $returned > 0 ? ($card ? 'Libertámos ' : 'Vamos reembolsar ').self::euro($returned).' da caução.' : null,
            $charged > 0 ? 'Ficaram '.self::euro($charged).' da caução (atraso e/ou danos).' : null,
            $outstanding > 0 ? 'Ficam por pagar '.self::euro($outstanding).', acima da caução: podes pagar com cartão, MB WAY ou Multibanco na página do acerto.' : null,
        ]);

        $this->notificacoes->notify(
            $userId,
            'deposit',
            "Caução da reserva {$ref}",
            $parts === [] ? 'A reserva terminou sem valores a acertar.' : implode(' ', $parts),
            $reservationId,
        );

        if ($outstanding > 0) {
            $refClient = $this->refWithClient($ref, $reservationId, $userId);
            foreach ($this->perfis->teamMemberIds(['admin']) as $memberId) {
                $this->notificacoes->notify(
                    $memberId,
                    'deposit',
                    'Valor em dívida',
                    "Reserva {$refClient}: ficaram por pagar ".self::euro($outstanding).' acima da caução. O cliente foi avisado e pode pagar na página do acerto.',
                    $reservationId,
                );
            }
        }
    }

    /**
     * Proposta de acerto: no estado `proposed` o cliente recebe o detalhe e o prazo para contestar; no
     * estado `review` (danos acima do limite) o Admin é avisado de que tem de rever primeiro.
     */
    private function settlementProposed(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $ref = ReservaService::reference($reservationId);
        $late = (float) ($event->data['late_fee'] ?? 0);
        $damage = (float) ($event->data['damage_fee'] ?? 0);
        $due = (float) ($event->data['amount_due'] ?? 0);
        $deposit = (float) ($event->data['deposit'] ?? 0);

        if ($event->string('status') === 'review') {
            $refClient = $this->refWithClient($ref, $reservationId, $userId);
            foreach ($this->perfis->teamMemberIds(['admin']) as $adminId) {
                $this->notificacoes->notify(
                    $adminId,
                    'deposit',
                    'Danos para aprovar',
                    "Reserva {$refClient}: danos de ".self::euro($damage).' (caução de '.self::euro($deposit).'). Revê o valor antes de o cliente ser avisado.',
                    $reservationId,
                );
            }

            return;
        }

        $detail = implode(' e ', array_filter([
            $late > 0 ? 'atraso '.self::euro($late) : null,
            $damage > 0 ? 'danos '.self::euro($damage) : null,
        ]));
        $fromDeposit = min($due, $deposit);
        $excess = round(max(0.0, $due - $deposit), 2);
        $deadlineAt = $event->string('contest_deadline');
        $deadline = $deadlineAt === null ? null : $this->dateTime(Carbon::parse($deadlineAt));

        $this->notificacoes->notify(
            $userId,
            'deposit',
            "Acerto da caução da reserva {$ref}",
            "Na devolução foram registados {$detail} (total ".self::euro($due).'). '
                .self::euro($fromDeposit).' saem da caução'.($excess > 0 ? ' e '.self::euro($excess).' ficam por pagar' : '').'. '
                .'Vê o detalhe e as fotografias na página do acerto'.($deadline !== null ? "; podes contestar até {$deadline}." : '.'),
            $reservationId,
        );
    }

    /** O cliente contestou: o Admin decide (nada é cobrado até lá). O motivo fica na página do acerto. */
    private function settlementDisputed(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        if ($reservationId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $ref = ReservaService::reference($reservationId);
        $clientName = $this->clientName($reservationId, $event->int('user_id'));
        $who = $clientName !== null ? "O cliente {$clientName}" : 'O cliente';

        foreach ($this->perfis->teamMemberIds(['admin']) as $adminId) {
            $this->notificacoes->notify(
                $adminId,
                'deposit',
                'Acerto contestado',
                "{$who} contestou o acerto da reserva {$ref} (".self::euro((float) ($event->data['amount_due'] ?? 0)).'). A cobrança está suspensa até decidires.',
                $reservationId,
            );
        }
    }

    /** Decisão do Admin sobre a contestação: o cliente sabe o valor final. */
    private function settlementDecided(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $due = (float) ($event->data['amount_due'] ?? 0);

        $this->notificacoes->notify(
            $userId,
            'deposit',
            'Decisão sobre o acerto da reserva '.ReservaService::reference($reservationId),
            $due > 0
                ? 'Revimos o acerto: o valor final é '.self::euro($due).'. A explicação está na página do acerto.'
                : 'Revimos o acerto: não há nada a cobrar. A caução é devolvida por inteiro.',
            $reservationId,
        );
    }

    /** O cliente pagou o que ficou em dívida: avisa o Admin. */
    private function debtPaid(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        if ($reservationId === null || ! $this->reservas->exists($reservationId)) {
            return;
        }

        $refClient = $this->refWithClient(ReservaService::reference($reservationId), $reservationId, $event->int('user_id'));

        foreach ($this->perfis->teamMemberIds(['admin']) as $adminId) {
            $this->notificacoes->notify(
                $adminId,
                'deposit',
                'Dívida paga',
                "Reserva {$refClient}: o cliente pagou ".self::euro((float) ($event->data['outstanding'] ?? 0)).' que estavam em dívida.',
                $reservationId,
            );
        }
    }

    /** Manutenção concluída por outra pessoa: avisa quem a abriu (ex.: o Staff que registou a avaria). */
    private function maintenanceCompleted(DomainEvent $event): void
    {
        $openedBy = $event->int('opened_by');
        if ($openedBy === null || $openedBy === $event->int('completed_by')) {
            return;
        }

        $name = $this->equipamentos->namesByIds([(int) $event->int('equipment_id')])[(int) $event->int('equipment_id')] ?? 'O equipamento';

        $this->notificacoes->notify(
            $openedBy,
            'catalog',
            'Manutenção concluída',
            "{$name} voltou a ficar disponível no catálogo.",
        );
    }

    /**
     * Nome do cliente da reserva, para as notificações da equipa (Staff e Admin). Usa o `user_id` do
     * evento ou, se não vier, o da reserva; null se o cliente já não existir.
     */
    private function clientName(int $reservationId, ?int $userId): ?string
    {
        $userId ??= $this->reservas->find($reservationId)?->user_id;
        if ($userId === null) {
            return null;
        }

        $name = $this->perfis->namesFor([(int) $userId])[(int) $userId] ?? null;

        return blank($name) ? null : $name;
    }

    /** "#0042 (João Silva)" ou só "#0042" se não houver nome. */
    private function refWithClient(string $ref, int $reservationId, ?int $userId): string
    {
        $name = $this->clientName($reservationId, $userId);

        return $name === null ? $ref : "{$ref} ({$name})";
    }

    private static function euro(float $value): string
    {
        return number_format($value, 2, ',', ' ').' €';
    }

    /** Véspera do início: SMS e notificação ao cliente. */
    private function reservationStarting(DomainEvent $event): void
    {
        $reservation = $this->activeReservation($event);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $day = $this->day($event->string('start_date'));
        $how = $this->startHow($reservation->id);
        $message = "A tua reserva {$ref} começa amanhã".($day !== '' ? ", {$day}" : '').'. '.$how;

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reminder',
            'A tua reserva começa amanhã',
            $message,
            $reservation->id,
            sms: config('app.name').": {$message}",
            email: false,
        );
    }

    /** Último dia: SMS e notificação ao cliente; email e notificação a toda a equipa. */
    private function reservationEnding(DomainEvent $event): void
    {
        $reservation = $this->activeReservation($event);
        if ($reservation === null) {
            return;
        }

        $ref = ReservaService::reference($reservation->id);
        $day = $this->day($event->string('end_date'));
        $return = $this->returnHow($reservation->id);

        $clientMessage = "A tua reserva {$ref} termina hoje".($day !== '' ? " ({$day})" : '').'. '.$return['client'];

        $this->notificacoes->notify(
            (int) $reservation->user_id,
            'reminder',
            'A tua reserva termina hoje',
            $clientMessage,
            $reservation->id,
            sms: config('app.name').": {$clientMessage}",
            email: false,
        );

        $refClient = $this->refWithClient($ref, $reservation->id, (int) $reservation->user_id);

        foreach ($this->perfis->teamMemberIds() as $memberId) {
            $this->notificacoes->notify(
                $memberId,
                'reminder',
                'Devolução a vencer',
                "A reserva {$refClient} termina hoje".($day !== '' ? " ({$day})" : '').'. '.$return['team'],
                $reservation->id,
            );
        }
    }

    /** Véspera das entregas (18h): aviso e email ao colaborador com as paragens de amanhã. */
    private function deliveriesTomorrow(DomainEvent $event): void
    {
        $staffId = $event->int('staff_id');
        $stops = collect((array) ($event->data['stops'] ?? []));
        if ($staffId === null || $stops->isEmpty()) {
            return;
        }

        $collections = $stops->where('type', Delivery::TYPE_COLLECTION)->count();
        $deliveries = $stops->count() - $collections;
        $parts = array_filter([
            $deliveries > 0 ? $deliveries.' '.($deliveries === 1 ? 'entrega' : 'entregas') : null,
            $collections > 0 ? $collections.' '.($collections === 1 ? 'recolha' : 'recolhas') : null,
        ]);
        $first = $this->time(($at = $stops->pluck('scheduled_at')->filter()->min()) === null ? null : Carbon::parse($at));

        // Texto como no mockup (ecrã 31): "Entregas amanhã · Tens 3 entregas e 2 recolhas agendadas para 12 dez."
        $this->notificacoes->notify(
            $staffId,
            $deliveries > 0 ? 'delivery' : 'pickup',
            $deliveries > 0 ? 'Entregas amanhã' : 'Recolhas amanhã',
            'Tens '.implode(' e ', $parts).' '.($stops->count() === 1 ? 'agendada' : 'agendadas').' para '.$this->day($event->string('date')).'.'
                .($first !== null ? " A primeira é às {$first}." : '')
                .' A rota otimizada está no painel.',
        );
    }

    private function reservation(DomainEvent $event): ?Reservation
    {
        $id = $event->int('reservation_id');

        return $id === null ? null : $this->reservas->find($id);
    }

    /** Reserva que ainda decorre (os lembretes não saem para reservas entretanto canceladas). */
    private function activeReservation(DomainEvent $event): ?Reservation
    {
        $reservation = $this->reservation($event);

        return $reservation !== null && in_array($reservation->status, ['confirmed', 'in_progress'], true)
            ? $reservation
            : null;
    }

    private function startHow(int $reservationId): string
    {
        $delivery = collect($this->logistica->pendingStopTimes($reservationId))
            ->firstWhere('type', Delivery::TYPE_DELIVERY);

        if ($delivery === null) {
            return 'O equipamento é levantado no armazém.';
        }

        $time = $this->time($delivery['scheduled_at']);

        return 'Entregamos o equipamento no local'.($time !== null ? " por volta das {$time}" : '').'.';
    }

    /** @return array{client: string, team: string} */
    private function returnHow(int $reservationId): array
    {
        $collection = collect($this->logistica->pendingStopTimes($reservationId))
            ->firstWhere('type', Delivery::TYPE_COLLECTION);

        if ($collection === null) {
            return [
                'client' => 'Devolve o equipamento no armazém.',
                'team' => 'Devolução no armazém.',
            ];
        }

        $at = $this->dateTime($collection['scheduled_at']);

        return [
            'client' => 'Vamos recolher o equipamento no local'.($at !== null ? " ({$at})" : '').'.',
            'team' => 'Recolha no local'.($at !== null ? " · {$at}" : '').'.',
        ];
    }

    /** "Entrega 12 dez, 16:00 · Recolha 15 dez, 10:00" ou "Levantamento no armazém". */
    private function stopsSummary(int $reservationId): string
    {
        $stops = $this->logistica->pendingStopTimes($reservationId);

        if ($stops === []) {
            return 'Levantamento no armazém';
        }

        return collect($stops)->map(fn (array $stop) => trim(
            ($stop['type'] === Delivery::TYPE_COLLECTION ? 'Recolha ' : 'Entrega ').($this->dateTime($stop['scheduled_at']) ?? '')
        ))->implode(' · ');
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

    private function day(?string $date): string
    {
        return $date === null ? '' : Carbon::parse($date)->locale('pt_PT')->translatedFormat('j M');
    }

    private function dateTime(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone((string) config('app.display_timezone'))->locale('pt_PT')->translatedFormat('j M, H:i');
    }

    private function time(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone((string) config('app.display_timezone'))->format('H:i');
    }
}
