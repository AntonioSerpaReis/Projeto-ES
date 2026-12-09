<?php

namespace App\Services\Equipamentos;

use App\Models\Equipment;
use App\Models\Maintenance;
use App\Services\Reservas\ReservedStockQueryService;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Catálogo de equipamentos (GET/POST/PUT/DELETE /catalogo) — equipamentosopenapi_1.yaml.
 * Usado pela API e pelas páginas (Catálogo, Detalhe, Admin · Inventário).
 */
class CatalogoService
{
    public const PER_PAGE = 12;

    /** Manutenções que retiram unidades do stock (as `completed` já voltaram). */
    private const MAINTENANCE_BLOCKING_STATUSES = ['scheduled', 'in_progress'];

    public function __construct(
        private readonly ReservedStockQueryService $reserved,
        private readonly CatalogHighlightsService $highlights,
    ) {}

    /**
     * @param  array{category?: array<int,string>, max_price?: float|int|string, start_date?: string, end_date?: string, available_only?: bool, search?: string, sort_by?: string, per_page?: int, page?: int}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;

        $query = $this->publicQuery();

        if ($start && $end) {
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
            'price_asc' => $query->orderBy('equipment.daily_rate')->orderBy('equipment.id'),
            'price_desc' => $query->orderByDesc('equipment.daily_rate')->orderBy('equipment.id'),
            'newest' => $query->orderByDesc('equipment.created_at')->orderByDesc('equipment.id'),
            default => $this->orderByPopularity($query),
        };

        return $query->paginate($filters['per_page'] ?? self::PER_PAGE, ['*'], 'page', $filters['page'] ?? null);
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

    /** Página de detalhe (/catalogo/{slug}). */
    public function findPublicBySlug(string $slug): ?Equipment
    {
        return $this->publicQuery()->with('media')->where('equipment.slug', $slug)->first();
    }

    /**
     * Relacionados: primeiro da mesma categoria, depois os mais populares.
     *
     * @return Collection<int, Equipment>
     */
    public function related(Equipment $equipment, int $limit = 3): Collection
    {
        $query = $this->publicQuery()->where('equipment.id', '<>', $equipment->id);
        $query->orderByRaw('equipment.category_id = ? DESC', [$equipment->category_id]);

        return $this->orderByPopularity($query)->limit($limit)->get();
    }

    /** Para o administrador: inclui equipamentos desativados. */
    public function find(int $id): ?Equipment
    {
        return Equipment::query()->with('category')->find($id);
    }

    public function completedRentals(Equipment $equipment): int
    {
        return $this->reserved->completedRentalsCount($equipment->id);
    }

    /**
     * Unidades livres por dia entre hoje e $months meses (reservas e manutenções descontadas do stock).
     * Só vêm os dias com alguma unidade ocupada; nos outros está livre o stock todo.
     *
     * @return array<string, int> [AAAA-MM-DD => unidades livres]
     */
    public function freeUnitsByDay(Equipment $equipment, int $months = 6): array
    {
        $from = now()->toDateString();
        $to = now()->addMonths($months)->toDateString();

        $used = $this->reserved->reservedByDay($equipment->id, $from, $to);

        foreach ($this->maintenanceByDay($equipment->id, $from, $to) as $day => $qty) {
            $used[$day] = ($used[$day] ?? 0) + $qty;
        }

        ksort($used);

        return array_map(fn (int $qty) => max(0, $equipment->stock_total - $qty), $used);
    }

    /**
     * Dias sem unidades livres (reservas + manutenções ≥ stock) entre hoje e $months meses.
     *
     * @return array<int, string> datas AAAA-MM-DD
     */
    public function fullyBookedDates(Equipment $equipment, int $months = 6): array
    {
        return array_keys(array_filter($this->freeUnitsByDay($equipment, $months), fn (int $free) => $free === 0));
    }

    /**
     * Unidades em manutenção por dia entre $from e $to (inclusive): manutenções agendadas ou em curso, do
     * início até à conclusão ou à previsão (sem previsão, até $to).
     *
     * @return array<string, int> [AAAA-MM-DD => quantidade]
     */
    public function maintenanceByDay(int $equipmentId, string $from, string $to): array
    {
        $days = [];

        $maintenances = Maintenance::query()
            ->where('equipment_id', $equipmentId)
            ->whereIn('status', self::MAINTENANCE_BLOCKING_STATUSES)
            ->where('started_at', '<=', "{$to} 23:59:59")
            ->get(['quantity', 'started_at', 'expected_end_at', 'completed_at']);

        foreach ($maintenances as $m) {
            $start = max($m->started_at->toDateString(), $from);
            $end = min(self::maintenanceEnd($m) ?? $to, $to);
            if ($end < $start) {
                continue;
            }

            foreach (CarbonPeriod::create($start, $end) as $day) {
                $key = $day->toDateString();
                $days[$key] = ($days[$key] ?? 0) + $m->quantity;
            }
        }

        return $days;
    }

    /**
     * Inventário do Admin: todos os equipamentos com as quantidades de hoje
     * (`reserved_quantity`, `maintenance_quantity`, `available_quantity`) e reservas futuras.
     *
     * @return Collection<int, Equipment>
     */
    public function inventory(): Collection
    {
        $today = now()->toDateString();
        $query = Equipment::query()->with('category')->orderBy('equipment.name');
        $this->withAvailability($query, $today, $today, false, withParts: true);

        $items = $query->get();
        $upcoming = $this->reserved->upcomingByEquipment($items->pluck('id')->all());

        return $items->each(fn (Equipment $e) => $e->setAttribute('upcoming_reservations', $upcoming[$e->id] ?? null));
    }

    /**
     * Último dia em que a manutenção tira unidades do stock (AAAA-MM-DD), ou null se não tem fim:
     * a conclusão; sem ela, a previsão — ou hoje, se a previsão já passou e continua por concluir.
     */
    public static function maintenanceEnd(Maintenance $m): ?string
    {
        if ($m->completed_at !== null) {
            return $m->completed_at->toDateString();
        }

        return $m->expected_end_at === null ? null : max($m->expected_end_at->toDateString(), now()->toDateString());
    }

    /** Manutenções corretivas por resolver (Admin · Inventário: "N avarias por resolver"). */
    public function openRepairs(): int
    {
        return Maintenance::query()
            ->where('type', 'corrective')
            ->whereIn('status', self::MAINTENANCE_BLOCKING_STATUSES)
            ->count();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Equipment
    {
        $data['slug'] = filled($data['slug'] ?? null) ? $data['slug'] : $this->uniqueSlug($data['name']);

        $equipment = Equipment::create($data);
        $this->highlights->flush();

        return $equipment->fresh('category');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Equipment $equipment, array $data): Equipment
    {
        $equipment->update($data);
        $this->highlights->flush();

        return $equipment->fresh('category');
    }

    /** Desativação lógica: o histórico de reservas não se apaga. */
    public function deactivate(Equipment $equipment): void
    {
        $equipment->update(['is_active' => false]);
        $this->highlights->flush();
    }

    /**
     * Junta fotos ao equipamento (MinIO/S3). A primeira foto passa a ser a `image_url`.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function addPhotos(Equipment $equipment, array $files): Equipment
    {
        foreach ($files as $file) {
            $equipment->addMedia($file)
                ->usingFileName(Str::uuid().'.'.$file->extension())
                ->toMediaCollection(Equipment::PHOTOS_COLLECTION);
        }

        return $this->photosChanged($equipment);
    }

    /**
     * Junta fotos a partir de ficheiros do servidor (ex.: as fotos de demonstração do catálogo),
     * sem apagar os originais.
     *
     * @param  array<int, string>  $paths
     */
    public function addPhotoFiles(Equipment $equipment, array $paths): Equipment
    {
        foreach ($paths as $path) {
            $equipment->addMedia($path)
                ->preservingOriginal()
                ->usingFileName(Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION))
                ->toMediaCollection(Equipment::PHOTOS_COLLECTION);
        }

        return $this->photosChanged($equipment);
    }

    private function photosChanged(Equipment $equipment): Equipment
    {
        $equipment->update(['image_url' => $equipment->fresh()->getFirstMediaUrl(Equipment::PHOTOS_COLLECTION) ?: null]);
        $this->highlights->flush();

        return $equipment->fresh(['category', 'media']);
    }

    /**
     * @return array<int, string>
     */
    public function photoUrls(Equipment $equipment): array
    {
        $urls = $equipment->getMedia(Equipment::PHOTOS_COLLECTION)->map->getUrl()->all();

        return $urls !== [] ? $urls : array_values(array_filter([$equipment->image_url]));
    }

    private function publicQuery(): Builder
    {
        return Equipment::query()
            ->with('category')
            ->where('equipment.is_active', true)
            ->whereHas('category', fn (Builder $q) => $q->where('is_visible', true));
    }

    private function orderByPopularity(Builder $query): Builder
    {
        [$sql, $bindings] = $this->reserved->popularitySql();

        return $query->orderByRaw("{$sql} DESC", $bindings)->orderBy('equipment.name');
    }

    /**
     * Junta `available_quantity` = max(stock_total − reservado − em manutenção, 0) no período
     * (e, com $withParts, `reserved_quantity` e `maintenance_quantity`).
     */
    private function withAvailability(Builder $query, string $start, string $end, bool $onlyAvailable, bool $withParts = false): void
    {
        [$reservedSql, $reservedBindings] = $this->reserved->reservedQuantitySql($start, $end);

        $in = implode(',', array_fill(0, count(self::MAINTENANCE_BLOCKING_STATUSES), '?'));
        // Fim do bloqueio: a conclusão; sem ela, a previsão (ou hoje, se já passou); sem previsão, nunca.
        $maintenanceSql = '(SELECT COALESCE(SUM(m.quantity), 0) FROM maintenances m'
            .' WHERE m.equipment_id = equipment.id'
            ." AND m.status IN ({$in})"
            .' AND m.started_at <= ?'
            ." AND COALESCE(m.completed_at, GREATEST(m.expected_end_at, ?), '9999-12-31 23:59:59') >= ?)";
        $maintenanceBindings = array_merge(
            self::MAINTENANCE_BLOCKING_STATUSES,
            ["{$end} 23:59:59", now()->startOfDay()->toDateTimeString(), "{$start} 00:00:00"],
        );

        $expr = "GREATEST(CAST(equipment.stock_total AS SIGNED) - {$reservedSql} - {$maintenanceSql}, 0)";
        $bindings = array_merge($reservedBindings, $maintenanceBindings);

        $query->select('equipment.*')->selectRaw("{$expr} as available_quantity", $bindings);

        if ($withParts) {
            $query->selectRaw("{$reservedSql} as reserved_quantity", $reservedBindings)
                ->selectRaw("{$maintenanceSql} as maintenance_quantity", $maintenanceBindings);
        }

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
