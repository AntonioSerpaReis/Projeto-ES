<?php

namespace App\Services\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Destaques do catálogo para a página inicial (categorias com contagem e equipamentos em destaque).
 * Em cache curta para não pesar na página mais visitada.
 */
class CatalogHighlightsService
{
    private const TTL_SECONDS = 600;

    private const VERSION_KEY = 'home.highlights.version';

    /** Invalida os destaques (chamado quando o Admin altera equipamentos ou categorias). */
    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);
    }

    private function key(string $name): string
    {
        return 'home.v'.Cache::get(self::VERSION_KEY, 0).".$name";
    }

    /**
     * @return Collection<int, array{id: int, name: string, slug: string, equipment_count: int}>
     */
    public function categories(int $limit = 4): Collection
    {
        return Cache::remember($this->key("categories.$limit"), self::TTL_SECONDS, fn () => Category::query()
            ->where('is_visible', true)
            ->withCount(['equipment' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'equipment_count' => $c->equipment_count,
            ]));
    }

    /**
     * @return Collection<int, array{id: int, slug: string, name: string, category: string, summary: ?string, daily_rate: float, image_url: ?string}>
     */
    public function featured(int $limit = 3): Collection
    {
        return Cache::remember($this->key("featured.$limit"), self::TTL_SECONDS, fn () => Equipment::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_visible', true))
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Equipment $e) => [
                'id' => $e->id,
                'slug' => $e->slug,
                'name' => $e->name,
                'category' => $e->category->name,
                // "Especificações resumidas" do cartão: até 3 valores das specs (ex.: Ativa · 2 vias · Bluetooth)
                'summary' => collect($e->specs ?? [])->filter(fn ($v) => is_scalar($v))->take(3)->implode(' · ') ?: $e->dimensions,
                'daily_rate' => (float) $e->daily_rate,
                'image_url' => $e->image_url,
            ]));
    }
}
