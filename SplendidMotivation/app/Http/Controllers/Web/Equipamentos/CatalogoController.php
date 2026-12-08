<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Http\Resources\Equipamentos\CategoryResource;
use App\Http\Resources\Equipamentos\EquipmentResource;
use App\Services\Equipamentos\CatalogoService;
use App\Services\Equipamentos\CategoriaService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo (ecrã 4, Figma 4:212) e Detalhe do equipamento (ecrã 11, Figma 12:835).
 * A primeira página do catálogo vem nas props; os filtros seguintes vão por GET /api/v1/catalogo.
 */
class CatalogoController extends Controller
{
    /** Grelha de 3 × 3 do mockup (igual ao PER_PAGE de Pages/Publico/Catalogo.jsx). */
    private const PER_PAGE = 9;

    public function __construct(
        private readonly CatalogoService $catalogo,
        private readonly CategoriaService $categorias,
    ) {}

    public function index(Request $request): Response
    {
        $category = $request->query('categoria');
        $filters = is_string($category) && $category !== '' ? ['category' => [$category]] : [];
        $page = $this->catalogo->list($filters + ['per_page' => self::PER_PAGE, 'page' => 1]);

        return Inertia::render('Publico/Catalogo', [
            'categories' => CategoryResource::collection($this->categorias->list())->resolve($request),
            'catalog' => [
                'total_found' => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'items' => EquipmentResource::collection($page->items())->resolve($request),
            ],
            'initialCategories' => $filters['category'] ?? [],
        ]);
    }

    public function show(Request $request, string $equipment): Response
    {
        $item = $this->catalogo->findPublicBySlug($equipment);
        abort_if($item === null, 404);

        return Inertia::render('Publico/EquipamentoDetalhe', [
            'equipment' => [
                ...(new EquipmentResource($item))->resolve($request),
                'photos' => $this->catalogo->photoUrls($item),
                'rentals_count' => $this->catalogo->completedRentals($item),
                // Unidades livres nos dias com reservas ou manutenções (calendário de disponibilidade).
                'free_by_day' => (object) $this->catalogo->freeUnitsByDay($item),
            ],
            'related' => EquipmentResource::collection($this->catalogo->related($item))->resolve($request),
        ]);
    }
}
