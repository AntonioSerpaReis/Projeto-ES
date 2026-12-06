<?php

namespace App\Services\Logistica;

use App\Models\Delivery;
use App\Models\DevolutionItem;
use App\Models\Rental;
use App\Models\Reservation;
use App\Services\Reservas\ReservaService;
use Illuminate\Support\Carbon;

/**
 * Movimentos do dia no armazém (logisticaopenapi_2.yaml: GET /movimentos, ecrã 25): levantamentos marcados
 * e devoluções a receber, com os indicadores do topo. "Hoje" e as datas seguem o fuso de apresentação.
 *
 * Devoluções: reservas `in_progress` cujo equipamento volta nesse dia (último dia do aluguer ou dia da
 * recolha marcada), as que já passaram do prazo e as recolhidas pela carrinha à espera de conferência.
 */
class MovimentosService
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly DevolucaoService $devolucoes,
    ) {}

    /** "Hoje" no fuso de quem usa o site (as datas na base de dados estão em UTC). */
    public static function today(): Carbon
    {
        return now(config('app.display_timezone'))->startOfDay();
    }

    /** @return array<string, mixed> formato do contrato (date, metrics, levantamentos_hoje, devolucoes_hoje) */
    public function day(Carbon $day): array
    {
        $day = $day->copy()->setTimezone(config('app.display_timezone'))->startOfDay();
        $pickups = $this->pickups($day);
        $returns = $this->returns($day);

        return [
            'date' => $day->toDateString(),
            'metrics' => [
                'pickups_today' => count($pickups),
                'pickups_completed' => count(array_filter($pickups, fn ($p) => $p['status'] === 'picked_up')),
                'returns_today' => count($returns),
                'overdue' => count(array_filter($returns, fn ($r) => $r['status'] === 'overdue')),
                'damages_reported_month' => (int) DevolutionItem::query()
                    ->where('condition_status', 'damaged')
                    ->whereBetween('created_at', [$day->copy()->startOfMonth()->utc(), $day->copy()->endOfMonth()->utc()])
                    ->count(),
            ],
            'levantamentos_hoje' => $pickups,
            'devolucoes_hoje' => $returns,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function pickups(Carbon $day): array
    {
        return $this->reservas->pickupsOn($day)->map(fn (Reservation $r) => [
            'reservation_id' => $r->id,
            'reference' => ReservaService::reference($r->id),
            'client_name' => (string) ($r->user?->name ?? __('Cliente')),
            'equipment_summary' => self::summary($r),
            'pickup_datetime' => $r->pickup_datetime?->toIso8601String(),
            'status' => $r->status === 'confirmed' ? 'pending' : 'picked_up',
        ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function returns(Carbon $day): array
    {
        $reservations = $this->reservas->inProgress();
        $ids = $reservations->pluck('id')->all();
        $rentals = Rental::query()->whereIn('reservation_id', $ids)->whereDoesntHave('devolution')->get()->keyBy('reservation_id');
        $collections = Delivery::query()
            ->whereIn('reservations_id', $ids)
            ->where('type', Delivery::TYPE_COLLECTION)
            ->orderBy('id')
            ->get()
            ->keyBy('reservations_id');

        $rows = [];
        foreach ($reservations as $r) {
            $rental = $rentals[$r->id] ?? null;
            if ($rental === null) {
                continue;
            }

            $collection = $collections[$r->id] ?? null;
            $collected = (bool) $collection?->is_delivered;
            $due = $this->devolucoes->dueDay($r, $collection);

            if (! $collected && ($due === null || $due->isAfter($day))) {
                continue;
            }

            $rows[] = [
                'reservation_id' => $r->id,
                'rental_id' => $rental->id,
                'reference' => ReservaService::reference($r->id),
                'client_name' => (string) ($r->user?->name ?? __('Cliente')),
                'equipment_summary' => self::summary($r),
                'end_date' => $due?->toDateString(),
                'status' => ! $collected && $due !== null && $due->isBefore($day) ? 'overdue' : 'due',
                // Extras (aditivos ao contrato): recolha no local e se a carrinha já trouxe o equipamento.
                'collection_scheduled_at' => $collection?->scheduled_at?->toIso8601String(),
                'collected' => $collected,
            ];
        }

        usort($rows, fn ($a, $b) => [$a['status'] !== 'overdue', $a['end_date']] <=> [$b['status'] !== 'overdue', $b['end_date']]);

        return $rows;
    }

    /** "Coluna Line Array ×2 · Painel LED ×1" */
    public static function summary(Reservation $reservation): string
    {
        return $reservation->items
            ->map(fn ($i) => ($i->getAttribute('equipment_name') ?? __('Equipamento')).' ×'.(int) $i->quantity)
            ->implode(' · ');
    }
}
