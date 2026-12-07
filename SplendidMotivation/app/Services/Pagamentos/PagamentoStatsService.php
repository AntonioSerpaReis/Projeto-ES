<?php

namespace App\Services\Pagamentos;

use App\Models\Payment;
use App\Support\Relatorios\Periodo;
use Illuminate\Support\Collection;

/**
 * Agregados de pagamentos para os relatórios do Admin. Só lê `payments`.
 *
 * Movimentos = dinheiro que entrou ou saiu: pagamentos do aluguer, cauções pagas (MB WAY/Multibanco),
 * cobranças acima da caução no cartão guardado e reembolsos. As cativações no cartão não são dinheiro
 * (o que delas fica retido aparece nos totais das devoluções).
 */
class PagamentoStatsService
{
    /**
     * Aluguer pago por encomenda no período (pela data do pagamento).
     *
     * @param  array<int, int>|null  $reservationIds  só estas encomendas
     * @return Collection<int, array{reservation_id: int, amount: float, month: string}>
     */
    public function paidByReservation(Periodo $periodo, ?array $reservationIds = null): Collection
    {
        return Payment::query()
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->whereBetween('created_at', $periodo->utc())
            ->when($reservationIds !== null, fn ($q) => $q->whereIn('reservations_id', $reservationIds))
            ->get(['reservations_id', 'amount', 'created_at'])
            ->groupBy('reservations_id')
            ->map(fn (Collection $rows, $id) => [
                'reservation_id' => (int) $id,
                'amount' => round((float) $rows->sum('amount'), 2),
                'month' => Periodo::monthOf($rows->min('created_at')),
            ])
            ->values();
    }

    /**
     * Reembolsos pedidos no período (pendentes ou feitos).
     *
     * @param  array<int, int>|null  $reservationIds
     */
    public function refunds(Periodo $periodo, ?array $reservationIds = null): float
    {
        return round((float) Payment::query()
            ->where('type', 'refund')
            ->whereIn('status', ['pending', 'completed'])
            ->whereBetween('created_at', $periodo->utc())
            ->when($reservationIds !== null, fn ($q) => $q->whereIn('reservations_id', $reservationIds))
            ->sum('amount'), 2);
    }

    /**
     * Últimos movimentos de dinheiro (contrato: `recent_movements`), com `label` para a página.
     *
     * @param  array<int, int>|null  $reservationIds
     * @return Collection<int, array{payment_id: int, date: string, reservations_id: int, type: string, payment_method: string, status: string, amount: float, label: string}>
     */
    public function movements(Periodo $periodo, int $limit = 50, ?array $reservationIds = null): Collection
    {
        return Payment::query()
            ->whereBetween('created_at', $periodo->utc())
            ->when($reservationIds !== null, fn ($q) => $q->whereIn('reservations_id', $reservationIds))
            ->where(fn ($q) => $q
                ->where(fn ($p) => $p->where('type', 'payment')->where('status', 'completed'))
                ->orWhere(fn ($r) => $r->where('type', 'refund')->whereIn('status', ['pending', 'completed']))
                // caução paga em dinheiro (MB WAY/Multibanco), devolvida ou não
                ->orWhere(fn ($d) => $d->where('type', 'deposit')->where('payment_method', '<>', 'credit_card')->whereIn('status', ['completed', 'refunded']))
                // cobrança acima da caução no cartão guardado (sem cartão associado à linha)
                ->orWhere(fn ($c) => $c->where('type', 'deposit')->where('payment_method', 'credit_card')->where('status', 'completed')
                    ->whereNotNull('captured_at')->whereNull('gateway_payment_method_id')))
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Payment $p) => [
                'payment_id' => $p->id,
                'date' => $p->created_at->toIso8601String(),
                'reservations_id' => (int) $p->reservations_id,
                'type' => $p->type,
                'payment_method' => $p->payment_method,
                'status' => $p->status,
                'amount' => round($p->type === 'refund' ? -(float) $p->amount : (float) $p->amount, 2),
                'label' => match (true) {
                    $p->type === 'payment' => __('Pagamento'),
                    $p->type === 'refund' => $p->status === 'pending' ? __('Reembolso (pendente)') : __('Reembolso'),
                    $p->payment_method === 'credit_card' => __('Atraso / danos'),
                    default => __('Caução'),
                },
            ]);
    }

    /** "Cartão", "MB WAY" ou "Multibanco". */
    public static function methodLabel(?string $method): string
    {
        return match ($method) {
            'credit_card' => __('Cartão'),
            'mbway' => 'MB WAY',
            'reference' => 'Multibanco',
            default => '—',
        };
    }
}
