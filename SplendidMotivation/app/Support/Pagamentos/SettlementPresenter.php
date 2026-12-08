<?php

namespace App\Support\Pagamentos;

use App\Models\DepositSettlement;
use App\Services\Logistica\AvariasQueryService;
use App\Services\Logistica\DevolucaoService;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Reservas\ReservaService;
use App\Services\Utilizadores\ProfileService;

/**
 * Acerto da caução no formato DepositSettlement de pagamentosopenapi_1.yaml (API e páginas). As avarias e a
 * taxa de atraso calculada (só para o Admin) vêm da Logística e o nome do cliente (só para o Admin) dos
 * Utilizadores, pelos Services deles.
 */
class SettlementPresenter
{
    public function __construct(
        private readonly AvariasQueryService $avarias,
        private readonly DevolucaoService $devolucoes,
        private readonly PagamentoQueryService $pagamentos,
        private readonly ProfileService $perfis,
    ) {}

    /** @return array<string, mixed> */
    public function present(DepositSettlement $s, bool $withClient = false): array
    {
        $reservationId = (int) $s->reservations_id;
        $amountDue = $s->amountDue();
        $deposit = (float) $s->deposit;
        $fromDeposit = round(min($amountDue, $deposit), 2);

        $data = [
            'reservation_id' => $reservationId,
            'order_reference' => ReservaService::reference($reservationId),
            'status' => (string) $s->status,
            'payment_method' => $s->payment_method,
            'payment_method_label' => $this->pagamentos->paymentMethodLabel($reservationId),
            'deposit' => $deposit,
            'late_fee' => (float) $s->late_fee,
            'damage_fee' => (float) $s->damage_fee,
            'amount_due' => $amountDue,
            'from_deposit' => $fromDeposit,
            'excess' => round(max(0.0, $amountDue - $deposit), 2),
            'proposed_late_fee' => (float) $s->proposed_late_fee,
            'proposed_damage_fee' => (float) $s->proposed_damage_fee,
            'contest_deadline' => $s->contest_deadline?->toIso8601String(),
            'can_contest' => $s->canContest(),
            'dispute_reason' => $s->dispute_reason,
            'disputed_at' => $s->disputed_at?->toIso8601String(),
            'decision_note' => $s->decision_note,
            'decided_at' => $s->decided_at?->toIso8601String(),
            'charged' => (float) $s->charged,
            'returned' => (float) $s->returned,
            'outstanding' => (float) $s->outstanding,
            'outstanding_paid' => $s->outstanding_paid_at !== null,
            'settled_at' => $s->settled_at?->toIso8601String(),
            'damages' => $this->avarias->forReservation($reservationId),
            'created_at' => $s->created_at?->toIso8601String(),
        ];

        if ($withClient) {
            $data['client_name'] = $this->perfis->namesFor([(int) $s->user_id])[(int) $s->user_id] ?? null;
            $data['suggested_late_fee'] = $this->devolucoes->suggestedLateFeeFor($reservationId);
        }

        return $data;
    }
}
