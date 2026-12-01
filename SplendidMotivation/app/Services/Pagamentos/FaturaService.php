<?php

namespace App\Services\Pagamentos;

use App\Models\Bill;

/**
 * Faturas (tabela `bills`). O PDF guardado no Object Storage entra na Fase 5 (Pagamentos).
 */
class FaturaService
{
    /** Fatura em vigor da reserva (a mais recente que não foi anulada). */
    public function findForReservation(int $reservationId): ?Bill
    {
        return Bill::query()
            ->where('reservations_id', $reservationId)
            ->where('status', '<>', 'cancelled')
            ->latest('id')
            ->first();
    }
}
