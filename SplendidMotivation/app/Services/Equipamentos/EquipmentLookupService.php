<?php

namespace App\Services\Equipamentos;

use App\Models\Equipment;

/**
 * Consultas simples à tabela `equipment` para outros domínios (as Reservas não leem a tabela
 * diretamente: precisam só do nome dos equipamentos e de pesquisar por nome).
 */
class EquipmentLookupService
{
    /**
     * Nomes dos equipamentos (inclui os desativados: continuam a aparecer no histórico).
     *
     * @param  array<int, int>  $ids
     * @return array<int, string> [id => nome]
     */
    public function namesByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Equipment::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Dados para mostrar um equipamento num cartão (carrinho): slug, primeira foto, specs e dimensões.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{slug: string, image_url: string|null, specs: array<string, mixed>|null, dimensions: string|null}>
     */
    public function cardsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Equipment::query()
            ->with('media')
            ->whereIn('id', array_values(array_unique($ids)))
            ->get()
            ->mapWithKeys(fn (Equipment $e) => [$e->id => [
                'slug' => $e->slug,
                'image_url' => $e->getFirstMediaUrl(Equipment::PHOTOS_COLLECTION) ?: $e->image_url,
                'specs' => $e->specs,
                'dimensions' => $e->dimensions,
            ]])
            ->all();
    }

    /**
     * Ids dos equipamentos cujo nome contém $term.
     *
     * @return array<int, int>
     */
    public function idsMatchingName(string $term): array
    {
        $escaped = addcslashes($term, '\\%_');

        return Equipment::query()
            ->where('name', 'like', "%{$escaped}%")
            ->pluck('id')
            ->all();
    }
}
