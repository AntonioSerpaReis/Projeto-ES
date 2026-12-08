<?php

namespace App\Services\Equipamentos;

use App\Exceptions\Equipamentos\CategoryHasEquipmentException;
use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Categorias (GET/POST/PUT/DELETE /categorias) — equipamentosopenapi_1.yaml.
 */
class CategoriaService
{
    public function __construct(private readonly CatalogHighlightsService $highlights) {}

    /**
     * Visitantes e clientes veem só as visíveis; o Admin vê todas.
     * Com $withCounts junta `equipment_count` (todos) e `active_equipment_count` (ativos).
     *
     * @return Collection<int, Category>
     */
    public function list(bool $includeHidden = false, bool $withCounts = false): Collection
    {
        return Category::query()
            ->unless($includeHidden, fn ($q) => $q->where('is_visible', true))
            ->when($withCounts, fn ($q) => $q->withCount([
                'equipment',
                'equipment as active_equipment_count' => fn ($e) => $e->where('is_active', true),
            ]))
            ->orderBy('id') // ordem de criação (a do negócio: Som, Iluminação, LED Wall...)
            ->get();
    }

    public function find(int $id): ?Category
    {
        return Category::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Category
    {
        $data['slug'] = filled($data['slug'] ?? null) ? $data['slug'] : $this->uniqueSlug($data['name']);

        $category = Category::create($data);
        $this->highlights->flush();

        return $category->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Category $category, array $data): Category
    {
        $category->update($data);
        $this->highlights->flush();

        return $category->fresh();
    }

    /**
     * Só elimina categorias sem equipamentos (incluindo os desativados, que guardam histórico).
     *
     * @throws CategoryHasEquipmentException
     */
    public function delete(Category $category): void
    {
        if ($category->equipment()->exists()) {
            throw new CategoryHasEquipmentException;
        }

        $category->delete();
        $this->highlights->flush();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'categoria';
        $slug = $base;

        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
