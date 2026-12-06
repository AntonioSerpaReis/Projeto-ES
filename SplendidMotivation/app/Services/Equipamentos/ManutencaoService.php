<?php

namespace App\Services\Equipamentos;

use App\Events\Equipamentos\MaintenanceCompleted;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manutenções de equipamentos (tabela `maintenances`; logisticaopenapi_2.yaml: /manutencoes, ecrã 22).
 *
 * Uma manutenção `scheduled` ou `in_progress` tira as unidades do stock (CatalogoService) desde
 * `started_at` até à conclusão; sem conclusão, até à previsão (`expected_end_at`) ou até hoje, se a previsão
 * já passou. Concluir devolve logo as unidades ao catálogo e ao calendário de reservas.
 */
class ManutencaoService
{
    /**
     * Manutenção corretiva aberta na devolução de um equipamento avariado: começa já (`in_progress`).
     */
    public function openCorrective(int $staffId, int $equipmentId, int $quantity, string $description, ?int $devolutionItemId = null): Maintenance
    {
        return Maintenance::query()->create([
            'staff_id' => $staffId,
            'equipment_id' => $equipmentId,
            'devolution_item_id' => $devolutionItemId,
            'quantity' => max(1, $quantity),
            'type' => 'corrective',
            'description' => $description,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
    }

    /**
     * Lista com filtros (`search` no nome do equipamento ou na descrição, `type`, `status`): por resolver
     * primeiro (em curso, agendadas), depois as concluídas mais recentes. Com `equipment_name`.
     *
     * @param  array{search?: string|null, type?: string|null, status?: string|null}  $filters
     * @return Collection<int, Maintenance>
     */
    public function list(array $filters = []): Collection
    {
        $query = Maintenance::query()->with('equipment:id,name');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($filters['search'])).'%';
            $query->where(fn (Builder $q) => $q->where('description', 'like', $term)
                ->orWhereHas('equipment', fn (Builder $e) => $e->where('name', 'like', $term)));
        }

        return $query
            ->orderByRaw("FIELD(status, 'in_progress', 'scheduled', 'completed')")
            ->orderByRaw("CASE WHEN status = 'completed' THEN NULL ELSE started_at END")
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get()
            ->each(fn (Maintenance $m) => $m->setAttribute('equipment_name', $m->equipment?->name));
    }

    /**
     * Indicadores do topo (contrato: `metrics`), mais o custo das concluídas no mês e as agendadas para
     * os próximos 30 dias (cartões do ecrã 22).
     *
     * @param  array<int, int>  $damagedItemIds  avarias registadas nas devoluções (Logística)
     * @return array{under_maintenance: int, scheduled: int, unresolved_breakdowns: int, scheduled_next_30_days: int, cost_this_month: float}
     */
    public function metrics(array $damagedItemIds): array
    {
        $tz = (string) config('app.display_timezone');
        $monthStart = now($tz)->startOfMonth()->utc();
        $monthEnd = now($tz)->endOfMonth()->utc();

        $resolved = $damagedItemIds === [] ? 0 : Maintenance::query()
            ->whereIn('devolution_item_id', $damagedItemIds)
            ->where('status', 'completed')
            ->distinct()
            ->count('devolution_item_id');

        return [
            'under_maintenance' => (int) Maintenance::query()->where('status', 'in_progress')->sum('quantity'),
            'scheduled' => Maintenance::query()->where('status', 'scheduled')->count(),
            'unresolved_breakdowns' => count($damagedItemIds) - $resolved,
            'scheduled_next_30_days' => Maintenance::query()->where('status', 'scheduled')
                ->where('started_at', '<=', now()->addDays(30))->count(),
            'cost_this_month' => round((float) Maintenance::query()->where('status', 'completed')
                ->whereBetween('completed_at', [$monthStart, $monthEnd])->sum('cost'), 2),
        ];
    }

    /**
     * Agenda uma manutenção (POST /manutencoes). `staff_id` = quem pede.
     *
     * @param  array{equipment_id: int, quantity?: int, type: string, description: string, status?: string, started_at: string, expected_end_at?: string|null, devolution_item_id?: int|null}  $data
     *
     * @throws ValidationException equipamento inexistente ou desativado, ou mais unidades do que o stock
     */
    public function schedule(User $staff, array $data): Maintenance
    {
        $equipment = Equipment::query()->find($data['equipment_id']);

        if ($equipment === null || ! $equipment->is_active) {
            throw ValidationException::withMessages(['equipment_id' => __('O equipamento não existe ou está desativado.')]);
        }

        $quantity = (int) ($data['quantity'] ?? 1);
        if ($quantity > (int) $equipment->stock_total) {
            throw ValidationException::withMessages(['quantity' => __('O equipamento só tem :count unidades.', ['count' => $equipment->stock_total])]);
        }

        $maintenance = Maintenance::query()->create([
            'staff_id' => $staff->id,
            'equipment_id' => $equipment->id,
            'devolution_item_id' => $data['devolution_item_id'] ?? null,
            'quantity' => $quantity,
            'type' => $data['type'],
            'description' => trim($data['description']),
            'status' => $data['status'] ?? 'scheduled',
            'started_at' => Carbon::parse($data['started_at']),
            'expected_end_at' => ! empty($data['expected_end_at']) ? Carbon::parse($data['expected_end_at']) : null,
        ]);

        return $maintenance->setAttribute('equipment_name', $equipment->name);
    }

    /**
     * Conclui a manutenção (POST /manutencoes/{id}/concluir): o equipamento volta a ficar disponível.
     *
     * @throws ModelNotFoundException (404)
     * @throws ValidationException já concluída (422)
     */
    public function complete(User $by, int $id, ?string $completedAt = null, ?float $cost = null): Maintenance
    {
        return DB::transaction(function () use ($by, $id, $completedAt, $cost) {
            /** @var Maintenance $maintenance */
            $maintenance = Maintenance::query()->with('equipment:id,name')->lockForUpdate()->findOrFail($id);

            if ($maintenance->status === 'completed') {
                throw ValidationException::withMessages(['maintenance' => __('A manutenção já se encontra concluída.')]);
            }

            $at = $completedAt !== null ? Carbon::parse($completedAt) : now();
            if ($at->lt($maintenance->started_at) && $maintenance->status === 'in_progress') {
                throw ValidationException::withMessages(['completed_at' => __('A conclusão não pode ser anterior ao início da manutenção.')]);
            }

            $maintenance->fill([
                'status' => 'completed',
                'completed_at' => $at,
                'cost' => $cost !== null ? round($cost, 2) : $maintenance->cost,
            ])->save();

            MaintenanceCompleted::dispatch($maintenance->id, (int) $maintenance->equipment_id, (int) $maintenance->staff_id, (int) $by->id);

            return $maintenance->setAttribute('equipment_name', $maintenance->equipment?->name);
        });
    }
}
