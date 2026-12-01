<?php

namespace App\Services\Equipamentos;

use App\Models\Equipment;

/**
 * Preços e disponibilidade de equipamentos para o carrinho e o checkout (domínio Reservas), que não
 * leem a tabela `equipment` diretamente. A disponibilidade é a do catálogo (CatalogoService):
 * stock_total − reservado (ReservedStockQueryService) − em manutenção, no período pedido.
 */
class DisponibilidadeService
{
    public function __construct(private readonly CatalogoService $catalogo) {}

    /**
     * Unidades livres entre $start e $end (inclusive), ou null se o equipamento não pode ser
     * alugado (não existe, está desativado ou a categoria está oculta).
     */
    public function availableQuantity(int $equipmentId, string $start, string $end): ?int
    {
        $equipment = $this->catalogo->findPublic($equipmentId, $start, $end);

        return $equipment === null ? null : (int) $equipment->getAttribute('available_quantity');
    }

    /**
     * Dados de preço dos equipamentos (inclui os desativados, para o carrinho os mostrar).
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{name: string, daily_rate: float, security_deposit: float}>
     */
    public function pricing(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Equipment::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->get(['id', 'name', 'daily_rate', 'security_deposit'])
            ->mapWithKeys(fn (Equipment $e) => [$e->id => [
                'name' => $e->name,
                'daily_rate' => (float) $e->daily_rate,
                'security_deposit' => (float) $e->security_deposit,
            ]])
            ->all();
    }

    /**
     * Bloqueia as linhas dos equipamentos até ao fim da transação (SELECT ... FOR UPDATE): dois
     * checkouts com o mesmo equipamento ficam em fila e o segundo já vê a reserva do primeiro.
     * Ordenado por id para evitar deadlocks. Tem de ser chamado dentro de uma transação.
     *
     * @param  array<int, int>  $ids
     */
    public function lockForBooking(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Equipment::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }
}
