<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Equipment;
use App\Services\Equipamentos\CatalogoService;
use App\Services\Equipamentos\CategoriaService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Disponibilidade (calendário central de inventário, RF10; sem frame no Figma: segue o Admin ·
 * Manutenção). Filtros no URL (?categoria=&equipamento=); a ocupação de cada mês vem da API
 * GET /api/v1/admin/equipamentos/{id}/calendario.
 */
class DisponibilidadeController extends Controller
{
    public function __construct(
        private readonly CatalogoService $catalogo,
        private readonly CategoriaService $categorias,
    ) {}

    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'categoria' => ['nullable', 'integer'],
            'equipamento' => ['nullable', 'integer'],
        ]);

        $equipment = $this->catalogo->inventory()
            ->sortBy([['is_active', 'desc'], ['name', 'asc']])
            ->map(fn (Equipment $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'category_id' => $e->category_id,
                'stock_total' => (int) $e->stock_total,
                'is_active' => (bool) $e->is_active,
            ])
            ->values();

        $category = isset($filters['categoria']) ? (int) $filters['categoria'] : null;
        $choices = $category === null ? $equipment : $equipment->where('category_id', $category)->values();
        $selected = $choices->firstWhere('id', (int) ($filters['equipamento'] ?? 0)) ?? $choices->first();

        return Inertia::render('Admin/Disponibilidade', [
            'categories' => $this->categorias->list(includeHidden: true)
                ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name])
                ->values(),
            'equipment' => $equipment,
            'filters' => [
                'categoria' => $category,
                'equipamento' => $selected['id'] ?? null,
            ],
        ]);
    }
}
