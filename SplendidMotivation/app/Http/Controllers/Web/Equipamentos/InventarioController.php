<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Equipamentos\UploadEquipmentPhotosRequest;
use App\Models\Category;
use App\Models\Equipment;
use App\Services\Equipamentos\CatalogoService;
use App\Services\Equipamentos\CategoriaService;
use App\Support\DemoData\AdminDemo;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Inventário (ecrã 19, Figma 46:1301) e Manutenção (ecrã 22).
 * O Inventário lê os dados reais; criar/editar/eliminar vai pela API /api/v1/catalogo e /categorias.
 * As fotos sobem por aqui (multipart, medialibrary → MinIO/S3).
 */
class InventarioController extends Controller
{
    public function __construct(
        private readonly CatalogoService $catalogo,
        private readonly CategoriaService $categorias,
    ) {}

    public function inventario(): Response
    {
        $equipment = $this->catalogo->inventory();
        $categories = $this->categorias->list(includeHidden: true, withCounts: true);

        $units = (int) $equipment->where('is_active', true)->sum('stock_total');
        $available = (int) $equipment->where('is_active', true)->sum('available_quantity');
        $reserved = (int) $equipment->where('is_active', true)->sum('reserved_quantity');
        $maintenance = (int) $equipment->where('is_active', true)->sum('maintenance_quantity');

        return Inertia::render('Admin/Inventario', [
            'stats' => [
                ['label' => 'Total de equipamentos', 'value' => (string) $units, 'hint' => trans_choice(':count categoria|:count categorias', $categories->count())],
                ['label' => 'Disponíveis', 'value' => (string) $available, 'hint' => ($units > 0 ? round($available * 100 / $units) : 0).'% do inventário'],
                ['label' => 'Alugados', 'value' => (string) $reserved, 'hint' => 'em reservas ativas'],
                ['label' => 'Em manutenção', 'value' => (string) $maintenance, 'hint' => trans_choice(':count avaria por resolver|:count avarias por resolver', $this->catalogo->openRepairs())],
            ],
            'categories' => $categories->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'is_visible' => (bool) $c->is_visible,
                'count' => (int) $c->equipment_count,
                'active_count' => (int) $c->active_equipment_count,
            ])->values(),
            'equipment' => $equipment->map(fn (Equipment $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'slug' => $e->slug,
                'reference' => $e->reference,
                'category_id' => $e->category_id,
                'category' => $e->category->name,
                'daily_rate' => (float) $e->daily_rate,
                'security_deposit' => (float) $e->security_deposit,
                'stock_total' => (int) $e->stock_total,
                'stock_available' => (int) $e->available_quantity,
                'is_active' => (bool) $e->is_active,
                'status' => $this->status($e),
                'dimensions' => $e->dimensions,
                'weight' => $e->weight !== null ? (float) $e->weight : null,
                'description' => $e->description,
                'image_url' => $e->image_url,
                'upcoming_reservations' => $e->upcoming_reservations,
            ])->values(),
        ]);
    }

    public function fotos(UploadEquipmentPhotosRequest $request, Equipment $equipment): RedirectResponse
    {
        $this->catalogo->addPhotos($equipment, $request->file('photos'));

        return back(); // a mensagem é mostrada pelo popup do Inventário
    }

    public function manutencao(): Response
    {
        return Inertia::render('Admin/Manutencao', AdminDemo::maintenance());
    }

    /** Estado mostrado na tabela: inativo, em manutenção (sem unidades livres), alugado ou disponível. */
    private function status(Equipment $e): string
    {
        return match (true) {
            ! $e->is_active => 'inactive',
            (int) $e->available_quantity === 0 && (int) $e->maintenance_quantity > 0 => 'maintenance',
            (int) $e->reserved_quantity > 0 => 'rented',
            default => 'available',
        };
    }
}
