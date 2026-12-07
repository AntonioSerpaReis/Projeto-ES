<?php

namespace App\Services\Pagamentos;

use App\Contracts\SavedCards;
use App\Exceptions\Pagamentos\CardInUseException;
use App\Exceptions\Pagamentos\CardNotFoundException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Models\Payment;
use App\Models\PaymentCustomer;
use App\Models\User;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\SavedCard;

/**
 * Métodos de pagamento do cliente: os cartões guardados no Stripe quando pagou uma reserva.
 *
 * Um cartão que garante a caução de uma reserva por terminar, ou com o acerto da caução por fechar, não se
 * pode remover: o CaucaoService usa-o para cativar ou renovar a caução até ao acerto. Nunca é usado para
 * cobrar acima da caução.
 */
class CartaoService
{
    /** Reservas por terminar: o cartão ainda pode ser preciso. */
    private const OPEN = ['pending', 'confirmed', 'in_progress'];

    public function __construct(
        private readonly SavedCards $cards,
        private readonly ReservaService $reservas,
    ) {}

    /**
     * Cartões do utilizador, com a indicação de quais estão em uso.
     *
     * @return list<array{card: SavedCard, in_use: bool}>
     *
     * @throws PaymentGatewayException
     */
    public function forUser(User $user): array
    {
        $customerId = $this->customerId($user);

        if ($customerId === null) {
            return [];
        }

        $cards = $this->cards->list($customerId);
        $inUse = $this->inUse(array_map(fn (SavedCard $card) => $card->id, $cards));

        return array_map(fn (SavedCard $card) => ['card' => $card, 'in_use' => in_array($card->id, $inUse, true)], $cards);
    }

    /**
     * @throws CardNotFoundException se o cartão não for do utilizador
     * @throws CardInUseException se garantir uma reserva por terminar
     * @throws PaymentGatewayException
     */
    public function remove(User $user, string $paymentMethodId): void
    {
        $customerId = $this->customerId($user);
        $owned = $customerId === null ? [] : array_map(fn (SavedCard $card) => $card->id, $this->cards->list($customerId));

        if (! in_array($paymentMethodId, $owned, true)) {
            throw new CardNotFoundException(__('Cartão não encontrado.'));
        }

        if ($this->inUse([$paymentMethodId]) !== []) {
            throw new CardInUseException(__('Este cartão garante a caução de uma reserva em curso. Poderá removê-lo depois da devolução.'));
        }

        $this->cards->detach($paymentMethodId);
    }

    private function customerId(User $user): ?string
    {
        return PaymentCustomer::query()->where('user_id', $user->id)->where('provider', 'stripe')->value('customer_id');
    }

    /**
     * Dos cartões dados, os que aparecem num pagamento ou caução de uma reserva por terminar ou com o
     * acerto da caução por fechar.
     *
     * @param  list<string>  $paymentMethodIds
     * @return list<string>
     */
    private function inUse(array $paymentMethodIds): array
    {
        if ($paymentMethodIds === []) {
            return [];
        }

        $rows = Payment::query()
            ->whereIn('gateway_payment_method_id', $paymentMethodIds)
            ->get(['reservations_id', 'gateway_payment_method_id']);

        $statuses = $this->reservas->statusesByIds($rows->pluck('reservations_id')->all());
        $settling = AcertoCaucaoService::openReservationIds();

        return $rows
            ->filter(fn (Payment $row) => in_array($statuses[$row->reservations_id] ?? null, self::OPEN, true)
                || in_array((int) $row->reservations_id, $settling, true))
            ->pluck('gateway_payment_method_id')
            ->unique()
            ->values()
            ->all();
    }
}
