<?php

namespace App\Services\Utilizadores;

use App\Models\User;
use App\Support\Relatorios\Periodo;

/**
 * Agregados de utilizadores para os relatórios do Admin: clientes (`role = user`) registados no período.
 */
class UtilizadoresStatsService
{
    public function newClients(Periodo $periodo): int
    {
        return User::query()->where('role', 'user')->whereBetween('created_at', $periodo->utc())->count();
    }

    /** @return array<string, int> [AAAA-MM => clientes novos], com todos os meses do período */
    public function newClientsByMonth(Periodo $periodo): array
    {
        $months = array_fill_keys($periodo->months(), 0);

        User::query()->where('role', 'user')->whereBetween('created_at', $periodo->utc())
            ->pluck('created_at')
            ->each(function ($at) use (&$months) {
                $month = Periodo::monthOf($at);
                if (isset($months[$month])) {
                    $months[$month]++;
                }
            });

        return $months;
    }
}
