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
