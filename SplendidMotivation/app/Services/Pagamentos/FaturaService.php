<?php

namespace App\Services\Pagamentos;

use App\Models\Bill;
use Illuminate\Support\Str;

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

    /** Última fatura da reserva, mesmo anulada (para a mostrar como "Anulada"). */
    public function latestForReservation(int $reservationId): ?Bill
    {
        return Bill::query()->where('reservations_id', $reservationId)->latest('id')->first();
    }

    /**
     * Das reservas indicadas, as que já têm fatura (em vigor ou anulada): só essas mostram "Descarregar fatura".
     *
     * @param  array<int, int>  $reservationIds
     * @return array<int, int>
     */
    public function reservationIdsWithInvoice(array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        return Bill::query()->whereIn('reservations_id', $reservationIds)->distinct()->pluck('reservations_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Anula a fatura em vigor de uma reserva cancelada (o valor é reembolsado). Idempotente.
     *
     * @return bool true se havia uma fatura em vigor
     */
    public function cancelForReservation(int $reservationId): bool
    {
        return Bill::query()
            ->where('reservations_id', $reservationId)
            ->where('status', '<>', 'cancelled')
            ->update(['status' => 'cancelled']) > 0;
    }

    /**
     * Emite a fatura (já paga) de uma reserva, se ainda não houver uma em vigor (idempotente).
     * A base tributável é o aluguer + a entrega; a caução não é faturada (é devolvida no fim).
     *
     * @param  array{subtotal: float, delivery_fee: float, tax_rate: float, vat_amount: float}  $summary  FinancialSummary
     */
    public function issueForReservation(int $reservationId, array $summary): Bill
    {
        $existing = $this->findForReservation($reservationId);

        if ($existing !== null) {
            return $existing;
        }

        $base = round($summary['subtotal'] + $summary['delivery_fee'], 2);

        $bill = Bill::query()->create([
            'reservations_id' => $reservationId,
            'invoice_number' => 'TMP-'.Str::uuid(), // trocado já a seguir pelo número sequencial
            'status' => 'paid',
            'subtotal' => $base,
            'tax_rate' => $summary['tax_rate'],
            'tax_amount' => $summary['vat_amount'],
            'total_amount' => round($base + $summary['vat_amount'], 2),
            'issued_at' => now(),
        ]);

        // Número sequencial a partir do id (único e sem corridas entre pedidos): "FT 2026/000123".
        $bill->invoice_number = sprintf('%s %d/%06d', config('pagamentos.invoice_prefix'), $bill->issued_at->year, $bill->id);
        $bill->save();

        return $bill;
    }
}
