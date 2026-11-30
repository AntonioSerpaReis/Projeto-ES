<?php

namespace App\Services\Reservas;

/**
 * Stock reservado de um equipamento num período, para outros domínios (o catálogo não lê
 * `reservations`/`reservation_items` diretamente). Devolve um fragmento SQL correlacionado
 * com a tabela `equipment` (alias/tabela `equipment` na consulta externa).
 */
class ReservedStockQueryService
{
    /**
     * Reservas que bloqueiam stock: estados ativos (ReservationQueryService::ACTIVE_STATUSES),
     * exceto `pending` com o bloqueio de checkout (`expires_at`) já expirado.
     * Intervalo inclusivo: reserva de 12 a 15 ocupa o dia 15.
     *
     * @return array{0: string, 1: array<int, mixed>} [sql, bindings]
     */
    public function reservedQuantitySql(string $startDate, string $endDate): array
    {
        $statuses = ReservationQueryService::ACTIVE_STATUSES;
        $in = implode(',', array_fill(0, count($statuses), '?'));

        $sql = '(SELECT COALESCE(SUM(ri.quantity), 0) FROM reservation_items ri'
            .' JOIN reservations r ON r.id = ri.reservation_id'
            .' WHERE ri.equipment_id = equipment.id'
            ." AND r.status IN ({$in})"
            ." AND (r.status <> 'pending' OR r.expires_at IS NULL OR r.expires_at > ?)"
            .' AND ri.start_date <= ? AND ri.end_date >= ?)';

        return [$sql, array_merge($statuses, [now()->toDateTimeString(), $endDate, $startDate])];
    }
}
