<?php

namespace App\Services\Pagamentos;

use App\Events\Pagamentos\DepositSettled;
use App\Events\Pagamentos\SettlementDecided;
use App\Events\Pagamentos\SettlementDisputed;
use App\Events\Pagamentos\SettlementProposed;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Exceptions\Pagamentos\SettlementNotAllowedException;
use App\Models\DepositSettlement;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acerto da caução depois da devolução (diagrama Processar Acerto), feito de forma justa para o cliente:
 *
 * 1. A devolução (`reservation.completed`) cria uma proposta com a taxa de atraso e os danos (com fotografias).
 *    Sem nada a cobrar, a caução é libertada logo.
 * 2. Danos acima de `pagamentos.acerto.approval_percent` % da caução, ou uma taxa de atraso acima da
 *    calculada pelo servidor (dias de atraso × preço diário), passam primeiro pelo Admin (`review`), que
 *    pode aprovar ou baixar os valores, nunca subir.
 * 3. O cliente é avisado e tem `pagamentos.acerto.contest_hours` para contestar (`proposed`). Se contestar
 *    (`disputed`), nada é cobrado até o Admin decidir; a decisão do Admin fecha o acerto.
 * 4. Só então a caução é acertada (`settled`): captura-se no máximo o valor cativado (o que o cliente
 *    autorizou no checkout) e o resto é libertado; em MB WAY/Multibanco fica a parte devida e o resto é
 *    reembolsado. O que passar a caução nunca é cobrado automaticamente: fica em dívida e o cliente paga-o
 *    pela página do acerto (DividaService).
 */
class AcertoCaucaoService
{
    public function __construct(
        private readonly CaucaoService $caucoes,
        private readonly ReembolsoService $reembolsos,
        private readonly PagamentoQueryService $pagamentos,
    ) {}

    /**
     * Cria a proposta de acerto (consumidor `pagamentos.acerto`). Idempotente: um evento repetido devolve
     * o acerto já existente.
     *
     * @param  array{devolution_id?: int|null, late_fee?: float|int|null, late_fee_suggested?: float|int|null, damage_fee?: float|int|null}  $data
     *
     * @throws PaymentGatewayException gateway indisponível ao libertar a caução (o evento volta a ser tentado)
     */
    public function propose(int $reservationId, int $userId, array $data): DepositSettlement
    {
        $existing = $this->forReservation($reservationId);
        if ($existing !== null) {
            return $existing;
        }

        $lateFee = round(max(0.0, (float) ($data['late_fee'] ?? 0)), 2);
        $damageFee = round(max(0.0, (float) ($data['damage_fee'] ?? 0)), 2);
        // Taxa calculada pelo servidor (dias de atraso × preço diário). Sem ela (evento antigo), qualquer taxa é revista.
        $suggestedLateFee = isset($data['late_fee_suggested']) ? round(max(0.0, (float) $data['late_fee_suggested']), 2) : null;
        $state = $this->pagamentos->depositState($reservationId);
        $deposit = in_array($state['state'], ['held', 'charged', 'scheduled'], true) ? (float) $state['amount'] : 0.0;
        $nothingDue = $lateFee + $damageFee <= 0;
        // Passa pelo Admin antes de o cliente ver: danos acima da percentagem da caução, ou taxa de atraso
        // acima da calculada (o Staff só a pode baixar sozinho).
        $needsApproval = ! $nothingDue && (
            $damageFee > round($deposit * (float) config('pagamentos.acerto.approval_percent') / 100, 2)
            || $lateFee > ($suggestedLateFee ?? 0.0) + 0.005
        );

        $settlement = DepositSettlement::query()->create([
            'reservations_id' => $reservationId,
            'user_id' => $userId,
            'devolution_id' => $data['devolution_id'] ?? null,
            'status' => $needsApproval ? DepositSettlement::REVIEW : DepositSettlement::PROPOSED,
            'payment_method' => $state['method'] ?? $this->pagamentos->paymentMethod($reservationId),
            'deposit' => $deposit,
            'proposed_late_fee' => $lateFee,
            'proposed_damage_fee' => $damageFee,
            'suggested_late_fee' => $suggestedLateFee,
            'late_fee' => $lateFee,
            'damage_fee' => $damageFee,
            'contest_deadline' => $needsApproval || $nothingDue ? null : $this->deadline(),
        ]);

        if ($nothingDue) {
            return $this->settle($settlement);
        }

        SettlementProposed::dispatch($settlement);

        return $settlement;
    }

    /**
     * O cliente contesta dentro do prazo: a cobrança fica suspensa até o Admin decidir.
     *
     * @throws SettlementNotAllowedException fora do prazo, já contestado ou já fechado
     */
    public function contest(DepositSettlement $settlement, string $reason): DepositSettlement
    {
        return DB::transaction(function () use ($settlement, $reason) {
            $settlement = DepositSettlement::query()->lockForUpdate()->findOrFail($settlement->id);

            if (! $settlement->canContest()) {
                throw new SettlementNotAllowedException(match ($settlement->status) {
                    DepositSettlement::DISPUTED => __('Este acerto já foi contestado. A equipa está a rever.'),
                    DepositSettlement::REVIEW => __('Este acerto ainda está a ser revisto pela equipa.'),
                    default => __('O prazo para contestar este acerto já terminou.'),
                });
            }

            $settlement->update([
                'status' => DepositSettlement::DISPUTED,
                'dispute_reason' => trim($reason),
                'disputed_at' => now(),
            ]);

            SettlementDisputed::dispatch($settlement);

            return $settlement;
        });
    }

    /**
     * Decisão do Admin. Em `review`: aprova (pode baixar) e começa o prazo do cliente. Em `disputed`:
     * decisão final e a caução é acertada logo. Os valores nunca sobem.
     *
     * @throws SettlementNotAllowedException o acerto não está à espera de decisão (409)
     * @throws ValidationException valores acima dos propostos (422)
     * @throws PaymentGatewayException gateway indisponível (a decisão não fica gravada; tentar de novo)
     */
    public function decide(DepositSettlement $settlement, User $admin, float $lateFee, float $damageFee, ?string $note): DepositSettlement
    {
        return DB::transaction(function () use ($settlement, $admin, $lateFee, $damageFee, $note) {
            $settlement = DepositSettlement::query()->lockForUpdate()->findOrFail($settlement->id);

            if (! in_array($settlement->status, [DepositSettlement::REVIEW, DepositSettlement::DISPUTED], true)) {
                throw new SettlementNotAllowedException(__('Este acerto não está à espera de uma decisão.'));
            }

            $lateFee = round(max(0.0, $lateFee), 2);
            $damageFee = round(max(0.0, $damageFee), 2);

            if ($lateFee > (float) $settlement->late_fee + 0.001 || $damageFee > (float) $settlement->damage_fee + 0.001) {
                throw ValidationException::withMessages([
                    $damageFee > (float) $settlement->damage_fee + 0.001 ? 'damage_fee' : 'late_fee' => __('Os valores só podem manter-se ou baixar.'),
                ]);
            }

            $wasReview = $settlement->status === DepositSettlement::REVIEW;
            $nothingDue = $lateFee + $damageFee <= 0;

            $settlement->update([
                'late_fee' => $lateFee,
                'damage_fee' => $damageFee,
                'decided_by' => $admin->id,
                'decided_at' => now(),
                'decision_note' => filled($note) ? trim((string) $note) : null,
                'status' => $wasReview && ! $nothingDue ? DepositSettlement::PROPOSED : $settlement->status,
                'contest_deadline' => $wasReview && ! $nothingDue ? $this->deadline() : $settlement->contest_deadline,
            ]);

            if ($wasReview && ! $nothingDue) {
                SettlementProposed::dispatch($settlement);

                return $settlement;
            }

            SettlementDecided::dispatch($settlement);

            return $this->settle($settlement);
        });
    }

    /**
     * Acertos cujo prazo para contestar terminou sem contestação (job ConcluirAcertosVencidos).
     *
     * @return int acertos fechados
     */
    public function settleDue(): int
    {
        $count = 0;

        $due = DepositSettlement::query()
            ->where('status', DepositSettlement::PROPOSED)
            ->where('contest_deadline', '<=', now())
            ->orderBy('contest_deadline')
            ->get();

        foreach ($due as $settlement) {
            try {
                $this->settle($settlement);
                $count++;
            } catch (PaymentGatewayException $e) {
                report($e); // volta a tentar na próxima execução
            }
        }

        return $count;
    }

    /**
     * Acerta a caução com os valores finais. Idempotente.
     *
     * @throws PaymentGatewayException
     */
    public function settle(DepositSettlement $settlement): DepositSettlement
    {
        return DB::transaction(function () use ($settlement) {
            $settlement = DepositSettlement::query()->lockForUpdate()->findOrFail($settlement->id);

            if ($settlement->status === DepositSettlement::SETTLED) {
                return $settlement;
            }

            $reservationId = (int) $settlement->reservations_id;
            $amountDue = $settlement->amountDue();
            $state = $this->pagamentos->depositState($reservationId);
            $method = $state['method'] ?? $settlement->payment_method;

            $result = $method === 'credit_card'
                ? $this->settleCard($reservationId, $amountDue, $state['state'] === 'held' ? (float) $state['amount'] : 0.0)
                : $this->settlePaidDeposit($reservationId, $amountDue, $state['state'] === 'charged' ? (float) $state['amount'] : 0.0);

            $settlement->update($result + ['status' => DepositSettlement::SETTLED, 'settled_at' => now()]);

            DepositSettled::dispatch(
                $reservationId,
                (int) $settlement->user_id,
                (string) $method,
                (float) $settlement->deposit,
                $result['charged'],
                $result['returned'],
                $result['outstanding'],
            );

            return $settlement;
        });
    }

    public function forReservation(int $reservationId): ?DepositSettlement
    {
        return DepositSettlement::query()->where('reservations_id', $reservationId)->first();
    }

    /**
     * Acertos para o Admin: por rever e contestados primeiro, depois a decorrer e fechados.
     *
     * @return Collection<int, DepositSettlement>
     */
    public function forAdmin(?string $status = null): Collection
    {
        return DepositSettlement::query()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByRaw("FIELD(status, 'disputed', 'review', 'proposed', 'settled')")
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();
    }

    /** @return array<string, int> [estado => n.º de acertos] */
    public function countsByStatus(): array
    {
        $counts = DepositSettlement::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect([DepositSettlement::REVIEW, DepositSettlement::PROPOSED, DepositSettlement::DISPUTED, DepositSettlement::SETTLED])
            ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])
            ->all();
    }

    /**
     * Estado do acerto de cada reserva (para o Histórico mostrar o link "Ver acerto").
     *
     * @param  array<int, int>  $reservationIds
     * @return array<int, array{status: string, outstanding: float, paid: bool}>
     */
    public function summariesByReservation(array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        return DepositSettlement::query()
            ->whereIn('reservations_id', array_values(array_unique($reservationIds)))
            ->get(['reservations_id', 'status', 'outstanding', 'outstanding_paid_at'])
            ->mapWithKeys(fn (DepositSettlement $s) => [(int) $s->reservations_id => [
                'status' => (string) $s->status,
                'outstanding' => (float) $s->outstanding,
                'paid' => $s->outstanding_paid_at !== null,
            ]])
            ->all();
    }

    /**
     * Reservas com um acerto por fechar: a caução tem de continuar cativada até lá.
     *
     * @return list<int>
     */
    public static function openReservationIds(): array
    {
        return DepositSettlement::query()->whereIn('status', DepositSettlement::OPEN)
            ->pluck('reservations_id')->map(fn ($id) => (int) $id)->all();
    }

    private function deadline(): Carbon
    {
        return now()->addHours((int) config('pagamentos.acerto.contest_hours'));
    }

    /**
     * Cartão: a caução está só cativada. Captura-se no máximo o valor cativado e o resto é libertado;
     * o que faltar fica em dívida (nunca se cobra o cartão guardado sem o cliente).
     *
     * @return array{charged: float, returned: float, outstanding: float}
     */
    private function settleCard(int $reservationId, float $amountDue, float $held): array
    {
        if ($amountDue <= 0) {
            $this->caucoes->release($reservationId);

            return ['charged' => 0.0, 'returned' => round($held, 2), 'outstanding' => 0.0];
        }

        $charged = $this->caucoes->capture($reservationId, $amountDue);

        return [
            'charged' => $charged,
            'returned' => round(max(0.0, $held - $charged), 2),
            'outstanding' => round(max(0.0, $amountDue - $charged), 2),
        ];
    }

    /**
     * MB WAY / Multibanco: a caução foi paga; fica a parte devida e devolve-se o resto por reembolso.
     *
     * @return array{charged: float, returned: float, outstanding: float}
     */
    private function settlePaidDeposit(int $reservationId, float $amountDue, float $paid): array
    {
        $retained = round(min($amountDue, $paid), 2);
        $toReturn = round($paid - $retained, 2);

        if ($toReturn > 0) {
            $this->reembolsos->refund($reservationId, $toReturn);
        }

        Payment::query()
            ->where('reservations_id', $reservationId)
            ->where('type', 'deposit')
            ->where('status', 'completed')
            ->whereNull('captured_at')
            ->update($retained > 0 ? ['captured_at' => now()] : ['status' => 'refunded']);

        return [
            'charged' => $retained,
            'returned' => $toReturn,
            'outstanding' => round(max(0.0, $amountDue - $retained), 2),
        ];
    }
}
