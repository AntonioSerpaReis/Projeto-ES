<?php

namespace App\Services\Notificacoes;

use App\Models\Delivery;
use App\Models\Notification;
use App\Services\Logistica\StaffActivityQueryService;
use Illuminate\Support\Collection;

/**
 * Botão de cada notificação do Staff/Admin (ecrã 31), que leva à encomenda:
 * - entrega/recolha atribuída a quem a vê → Entrega em Curso dessa paragem (/ops/entregas/{id});
 * - outra notificação de uma reserva (nova reserva, devolução a vencer...) → /ops/reservas/{id};
 * - "Entregas/Recolhas amanhã" (sem reserva) → painel desse dia.
 * A paragem atribuída pede-se à Logística (StaffActivityQueryService).
 */
class NotificationLinkService
{
    public function __construct(private readonly StaffActivityQueryService $logistica) {}

    /**
     * @param  Collection<int, Notification>  $notifications
     * @return array<int, array{label: string, href: string}> [id da notificação => botão]
     */
    public function forStaff(int $userId, Collection $notifications): array
    {
        $assigned = $this->logistica->assignedStopIds(
            $userId,
            $notifications->pluck('reservations_id')->filter()->map(fn ($id) => (int) $id)->all(),
        );

        $links = [];
        foreach ($notifications as $n) {
            $links[$n->id] = $this->linkFor($n, $assigned);
        }

        return $links;
    }

    /**
     * @param  array<int, array<string, int>>  $assigned
     * @return array{label: string, href: string}
     */
    private function linkFor(Notification $n, array $assigned): array
    {
        $reservationId = $n->reservations_id === null ? null : (int) $n->reservations_id;
        $stopType = match ($n->type) {
            'delivery' => Delivery::TYPE_DELIVERY,
            'pickup' => Delivery::TYPE_COLLECTION,
            default => null,
        };

        if ($reservationId !== null && $stopType !== null && isset($assigned[$reservationId][$stopType])) {
            return ['label' => 'Ver encomenda', 'href' => route('ops.entregas.show', $assigned[$reservationId][$stopType], false)];
        }

        if ($reservationId !== null) {
            return ['label' => 'Ver encomenda', 'href' => route('ops.reservas.show', $reservationId, false)];
        }

        // Aviso da véspera (18h): o painel do dia seguinte ao do aviso.
        $day = $n->created_at?->copy()->setTimezone((string) config('app.display_timezone'))->addDay()->toDateString();
        $isCollection = $n->type === 'pickup';

        return [
            'label' => $isCollection ? 'Ver recolhas' : 'Ver entregas',
            'href' => route($isCollection ? 'ops.recolhas' : 'ops.entregas', array_filter(['date' => $day]), false),
        ];
    }
}
