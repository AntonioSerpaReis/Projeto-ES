<?php

namespace App\Services\Reservas;

use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Support\Relatorios\Periodo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Agregados de reservas para os relatórios do Admin. Só lê `reservations` e `reservation_items`.
 *
 * Uma reserva conta quando foi paga (`confirmed`, `in_progress` ou `completed`), na data em que foi feita.
 * A receita de cada equipamento é preço diário × dias × quantidade, com IVA (como no checkout).
 */
class ReservaStatsService
{
    public const PAID = ['confirmed', 'in_progress', 'completed'];

    public function count(Periodo $periodo, ?int $equipmentId = null): int
    {
        return $this->paid($periodo, $equipmentId)->count();
    }

    /** @return array<string, int> [AAAA-MM => reservas], com todos os meses do período */
    public function countByMonth(Periodo $periodo, ?int $equipmentId = null): array
    {
        $months = array_fill_keys($periodo->months(), 0);

        $this->paid($periodo, $equipmentId)->pluck('created_at')->each(function ($at) use (&$months) {
            $month = Periodo::monthOf($at);
            if (isset($months[$month])) {
                $months[$month]++;
            }
        });

        return $months;
    }

    /**
     * Equipamentos em mais reservas pagas no período.
     *
     * @return array<int, int> [equipment_id => reservas], do maior para o menor
     */
    public function topEquipmentByReservations(Periodo $periodo, int $limit = 5): array
    {
        return ReservationItem::query()
            ->whereIn('reservation_id', $this->paid($periodo)->select('id'))
            ->selectRaw('equipment_id, COUNT(DISTINCT reservation_id) as total')
            ->groupBy('equipment_id')
            ->orderByDesc('total')
            ->orderBy('equipment_id')
            ->limit($limit)
            ->pluck('total', 'equipment_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** Reservas a decorrer ou por começar (pagas e ainda não devolvidas). */
    public function active(?int $equipmentId = null): int
    {
        return $this->withEquipment(Reservation::query()->whereIn('status', ['confirmed', 'in_progress']), $equipmentId)->count();
    }

    /** Unidades reservadas para o dia (o intervalo é inclusivo, como no anti double-booking). */
    public function unitsRentedOn(Carbon $day, ?int $equipmentId = null): int
    {
        return (int) ReservationItem::query()
            ->whereHas('reservation', fn (Builder $q) => $q->whereIn('status', ['confirmed', 'in_progress']))
            ->when($equipmentId, fn ($q) => $q->where('equipment_id', $equipmentId))
            ->whereDate('start_date', '<=', $day->toDateString())
            ->whereDate('end_date', '>=', $day->toDateString())
            ->sum('quantity');
    }

    /**
     * Últimas reservas feitas (sem as que expiraram por pagar), com o cliente e os itens.
     *
     * @return Collection<int, Reservation>
     */
    public function recent(int $limit = 5, ?int $equipmentId = null): Collection
    {
        return $this->withEquipment(Reservation::query(), $equipmentId)
            ->with(['items', 'user:id,name'])
            ->where(fn (Builder $q) => $q->where('status', '<>', 'pending')->orWhere('expires_at', '>', now()))
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Receita de aluguer por item das reservas pagas feitas no período (com IVA).
     *
     * @return Collection<int, array{reservation_id: int, equipment_id: int, month: string, amount: float}>
     */
    public function itemRevenue(Periodo $periodo, ?int $equipmentId = null): Collection
    {
        $tax = 1 + (float) config('pagamentos.checkout.tax_rate') / 100;

        return ReservationItem::query()
            ->with('reservation:id,created_at')
            ->whereIn('reservation_id', $this->paid($periodo)->select('id'))
            ->when($equipmentId, fn ($q) => $q->where('equipment_id', $equipmentId))
            ->get()
            ->map(fn (ReservationItem $i) => [
                'reservation_id' => (int) $i->reservation_id,
                'equipment_id' => (int) $i->equipment_id,
                'month' => Periodo::monthOf($i->reservation->created_at),
                'amount' => round((float) $i->price_per_day * (int) $i->quantity * CarrinhoService::rentalDays($i->start_date, $i->end_date) * $tax, 2),
            ]);
    }

    /** Reservas canceladas no período (pela data da última alteração). */
    public function cancelled(Periodo $periodo, ?int $equipmentId = null): int
    {
        return $this->withEquipment(Reservation::query()->where('status', 'cancelled'), $equipmentId)
            ->whereBetween('updated_at', $periodo->utc())
            ->count();
    }

    /**
     * Reservas com o equipamento (ids), para filtrar os agregados de outros domínios por equipamento.
     *
     * @return array<int, int>
     */
    public function idsWithEquipment(int $equipmentId): array
    {
        return ReservationItem::query()->where('equipment_id', $equipmentId)->distinct()->pluck('reservation_id')->map(fn ($id) => (int) $id)->all();
    }

    private function paid(Periodo $periodo, ?int $equipmentId = null): Builder
    {
        return $this->withEquipment(Reservation::query(), $equipmentId)
            ->whereIn('status', self::PAID)
            ->whereBetween('created_at', $periodo->utc());
    }

    private function withEquipment(Builder $query, ?int $equipmentId): Builder
    {
        return $query->when($equipmentId, fn (Builder $q) => $q->whereHas('items', fn (Builder $i) => $i->where('equipment_id', $equipmentId)));
    }
}
