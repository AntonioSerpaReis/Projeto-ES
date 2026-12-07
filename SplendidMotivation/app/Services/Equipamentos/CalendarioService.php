<?php

namespace App\Services\Equipamentos;

use App\Models\Equipment;
use App\Models\Maintenance;
use App\Services\Reservas\ReservaService;
use App\Services\Reservas\ReservedStockQueryService;
use App\Services\Utilizadores\ProfileService;
use Carbon\CarbonPeriod;

/**
 * Calendário de disponibilidade de um equipamento (Admin · Disponibilidade; equipamentosopenapi_1.yaml:
 * GET /admin/equipamentos/{id}/calendario). Dia a dia: stock, reservado, em manutenção e livre, com a
 * mesma regra do anti double-booking; e as reservas e manutenções do período como eventos.
 *
 * As reservas vêm da Reservas API (ReservedStockQueryService) e os nomes dos clientes da Utilizadores
 * API (ProfileService): este domínio só lê `equipment` e `maintenances`.
 */
class CalendarioService
{
    public function __construct(
        private readonly CatalogoService $catalogo,
        private readonly ReservedStockQueryService $reserved,
        private readonly ProfileService $perfis,
    ) {}

    /**
     * @return array{equipment: array<string, mixed>, from: string, to: string, days: list<array<string, int|string>>, events: list<array<string, mixed>>}
     */
    public function forEquipment(Equipment $equipment, string $from, string $to): array
    {
        $stock = (int) $equipment->stock_total;
        $reserved = $this->reserved->reservedByDay($equipment->id, $from, $to);
        $maintenance = $this->catalogo->maintenanceByDay($equipment->id, $from, $to);

        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $key = $day->toDateString();
            $r = (int) ($reserved[$key] ?? 0);
            $m = (int) ($maintenance[$key] ?? 0);
            $days[] = ['date' => $key, 'stock' => $stock, 'reserved' => $r, 'maintenance' => $m, 'available' => max(0, $stock - $r - $m)];
        }

        return [
            'equipment' => [
                'id' => $equipment->id,
                'name' => $equipment->name,
                'stock_total' => $stock,
                'is_active' => (bool) $equipment->is_active,
            ],
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'events' => [...$this->reservationEvents($equipment->id, $from, $to), ...$this->maintenanceEvents($equipment->id, $from, $to)],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function reservationEvents(int $equipmentId, string $from, string $to): array
    {
        $bookings = $this->reserved->bookingsForEquipment($equipmentId, $from, $to);
        $names = $this->perfis->namesFor(array_column($bookings, 'user_id'));

        return array_map(fn (array $b) => [
            'type' => 'reservation',
            'id' => $b['reservation_id'],
            'title' => ReservaService::reference($b['reservation_id']).' · '.($names[$b['user_id']] ?? __('Cliente')),
            'status' => $b['status'],
            'start' => $b['start'],
            'end' => $b['end'],
            'quantity' => $b['quantity'],
        ], $bookings);
    }

    /** @return list<array<string, mixed>> */
    private function maintenanceEvents(int $equipmentId, string $from, string $to): array
    {
        return Maintenance::query()
            ->where('equipment_id', $equipmentId)
            ->where('started_at', '<=', "{$to} 23:59:59")
            ->orderBy('started_at')
            ->get()
            ->map(function (Maintenance $m) use ($to) {
                $start = $m->started_at->toDateString();

                return [
                    'type' => 'maintenance',
                    'id' => $m->id,
                    'title' => __('Manutenção').($m->description ? ' · '.str($m->description)->limit(60) : ''),
                    'status' => (string) $m->status,
                    'start' => $start,
                    // Sem conclusão nem previsão, ocupa até ao fim do período pedido.
                    'end' => max($start, CatalogoService::maintenanceEnd($m) ?? $to),
                    'quantity' => (int) $m->quantity,
                ];
            })
            ->filter(fn (array $e) => $e['end'] >= $from)
            ->values()
            ->all();
    }
}
