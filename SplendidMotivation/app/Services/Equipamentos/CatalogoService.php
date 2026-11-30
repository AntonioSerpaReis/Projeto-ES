<?php

namespace App\Services\Equipamentos;

use App\Models\Equipment;
use App\Services\Reservas\ReservedStockQueryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Catálogo de equipamentos (GET/POST/PUT/DELETE /catalogo) — equipamentosopenapi_1.yaml.
 */
class CatalogoService
{
    public const PER_PAGE = 12;

    /** Manutenções que retiram unidades do stock (as `completed` já voltaram). */
    private const MAINTENANCE_BLOCKING_STATUSES = ['scheduled', 'in_progress'];

    public function __construct(private readonly ReservedStockQueryService $reserved) {}

    /**
     * @param  array{category?: array<int,string>, max_price?: float|int|string, start_date?: string, end_date?: string, available_only?: bool, search?: string, sort_by?: string, per_page?: int}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;
        $hasPeriod = $start && $end;

        $query = $this->publicQuery();

        if ($hasPeriod) {
            $this->withAvailability($query, $start, $end, (bool) ($filters['available_only'] ?? false));
        }

        $query
            ->when($filters['category'] ?? null, fn (Builder $q, array $slugs) => $q->whereHas(
                'category', fn (Builder $c) => $c->whereIn('slug', $slugs)
            ))
            ->when(isset($filters['max_price']), fn (Builder $q) => $q->where('equipment.daily_rate', '<=', $filters['max_price']))
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(fn (Builder $w) => $w->where('equipment.name', 'like', $term)
                    ->orWhere('equipment.reference', 'like', $term)
                    ->orWhere('equipment.description', 'like', $term));
            });

        match ($filters['sort_by'] ?? 'most_popular') {
            'price_asc' => $query->orderBy('equipment.daily_rate'),
            'price_desc' => $query->orderByDesc('equipment.daily_rate'),
            'newest' => $query->orderByDesc('equipment.created_at')->orderByDesc('equipment.id'),
            default => $query->withCount('reservationItems')
                ->orderByDesc('reservation_items_count')
                ->orderBy('equipment.name'),
        };

        return $query->paginate($filters['per_page'] ?? self::PER_PAGE);
    }

    /** Detalhe público: só equipamentos ativos de categorias visíveis. */
    public function findPublic(int $id, ?string $start, ?string $end): ?Equipment
    {
        $query = $this->publicQuery()->where('equipment.id', $id);

        if ($start && $end) {
            $this->withAvailability($query, $start, $end, false);
        }

        return $query->first();
    }

    /** Para o administrador: inclui equipamentos desativados. */
    public function find(int $id): ?Equipment
    {
        return Equipment::query()->with('category')->find($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Equipment
    {
        $data['slug'] = filled($data['slug'] ?? null) ? $data['slug'] : $this->uniqueSlug($data['name']);

        return Equipment::create($data)->fresh('category');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Equipment $equipment, array $data): Equipment
    {
        $equipment->update($data);

        return $equipment->fresh('category');
    }

    /** Desativação lógica: o histórico de reservas não se apaga. */
    public function deactivate(Equipment $equipment): void
    {
        $equipment->update(['is_active' => false]);
    }

    private function publicQuery(): Builder
    {
        return Equipment::query()
            ->with('category')
            ->where('equipment.is_active', true)
            ->whereHas('category', fn (Builder $q) => $q->where('is_visible', true));
    }

    /**
     * Junta `available_quantity` = max(stock_total − reservado − em manutenção, 0) no período.
     */
    private function withAvailability(Builder $query, string $start, string $end, bool $onlyAvailable): void
    {
        [$reservedSql, $reservedBindings] = $this->reserved->reservedQuantitySql($start, $end);

        $in = implode(',', array_fill(0, count(self::MAINTENANCE_BLOCKING_STATUSES), '?'));
        $maintenanceSql = '(SELECT COALESCE(SUM(m.quantity), 0) FROM maintenances m'
            .' WHERE m.equipment_id = equipment.id'
            ." AND m.status IN ({$in})"
            .' AND m.started_at <= ? AND (m.completed_at IS NULL OR m.completed_at >= ?))';
        $maintenanceBindings = array_merge(
            self::MAINTENANCE_BLOCKING_STATUSES,
            ["{$end} 23:59:59", "{$start} 00:00:00"],
        );

        $expr = "GREATEST(equipment.stock_total - {$reservedSql} - {$maintenanceSql}, 0)";
        $bindings = array_merge($reservedBindings, $maintenanceBindings);

        $query->selectRaw("equipment.*, {$expr} as available_quantity", $bindings);

        if ($onlyAvailable) {
            $query->whereRaw("{$expr} > 0", $bindings);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'equipamento';
        $slug = $base;

        for ($i = 2; Equipment::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
