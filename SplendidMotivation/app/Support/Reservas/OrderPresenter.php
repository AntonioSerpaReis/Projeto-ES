<?php

namespace App\Support\Reservas;

use App\Models\CartItem;
use App\Models\ReservationItem;
use App\Services\Equipamentos\EquipmentLookupService;
use App\Services\Reservas\CarrinhoService;
use Illuminate\Support\Collection;

/**
 * Formato das páginas Inertia do carrinho, checkout, pagamento, confirmação e fatura
 * (resources/js/Pages/Cliente). Os valores vêm sempre do servidor (CarrinhoService/CheckoutService):
 * o React só os mostra.
 */
class OrderPresenter
{
    public function __construct(private readonly EquipmentLookupService $equipment) {}

    /**
     * Linhas do carrinho com o total de cada uma (daily_rate × dias × quantidade).
     *
     * @param  Collection<int, CartItem>  $items  itens com preços (CarrinhoService::items)
     * @return array<int, array<string, mixed>>
     */
    public function cartItems(Collection $items): array
    {
        $cards = $this->equipment->cardsByIds($items->pluck('equipment_id')->all());

        return $items->map(function (CartItem $item) use ($cards) {
            $card = $cards[$item->equipment_id] ?? [];
            $days = CarrinhoService::rentalDays($item->start_date, $item->end_date);
            $rate = (float) $item->getAttribute('daily_rate');

            return [
                'id' => $item->id,
                'equipment_id' => $item->equipment_id,
                'slug' => $card['slug'] ?? null,
                'image_url' => $card['image_url'] ?? null,
                'specs' => $card['specs'] ?? null,
                'dimensions' => $card['dimensions'] ?? null,
                'name' => (string) $item->getAttribute('equipment_name'),
                'daily_rate' => $rate,
                'quantity' => (int) $item->quantity,
                'start_date' => $item->start_date->toDateString(),
                'end_date' => $item->end_date->toDateString(),
                'days' => $days,
                'subtotal' => round($rate * $days * $item->quantity, 2),
                'deposit' => round((float) $item->getAttribute('security_deposit') * $item->quantity, 2),
            ];
        })->values()->all();
    }

    /**
     * Linhas de uma reserva (preço diário congelado no checkout).
     *
     * @param  Collection<int, ReservationItem>  $items  com `equipment_name` (ReservaService::find)
     * @return array<int, array<string, mixed>>
     */
    public function reservationItems(Collection $items): array
    {
        return $items->map(function (ReservationItem $item) {
            $days = CarrinhoService::rentalDays($item->start_date, $item->end_date);
            $rate = (float) $item->price_per_day;

            return [
                'id' => $item->id,
                'name' => (string) ($item->getAttribute('equipment_name') ?? __('Equipamento')),
                'daily_rate' => $rate,
                'quantity' => (int) $item->quantity,
                'start_date' => $item->start_date->toDateString(),
                'end_date' => $item->end_date->toDateString(),
                'days' => $days,
                'subtotal' => round($rate * $days * $item->quantity, 2),
            ];
        })->values()->all();
    }

    /**
     * Totais do cartão "Resumo da encomenda" a partir do FinancialSummary do servidor.
     *
     * @param  array{subtotal: float, delivery_fee: float, deposit_amount: float, tax_rate: float, vat_amount: float, total_amount: float}  $summary
     * @return array{subtotal: float, delivery_fee: float, deposit: float, tax_rate: float, vat: float, total: float}
     */
    public function totals(array $summary): array
    {
        return [
            'subtotal' => $summary['subtotal'],
            'delivery_fee' => $summary['delivery_fee'],
            'deposit' => $summary['deposit_amount'],
            'tax_rate' => $summary['tax_rate'],
            'vat' => $summary['vat_amount'],
            'total' => $summary['total_amount'],
        ];
    }

    /**
     * Nome do método de pagamento como aparece no ecrã: "Visa •••• 4242" quando se conhecem a marca e os
     * últimos 4 dígitos do cartão, senão "Cartão", "MB WAY" ou "Multibanco".
     */
    public static function paymentMethodLabel(?string $method, ?string $cardBrand = null, ?string $cardLast4 = null): string
    {
        if ($method === 'credit_card' && $cardLast4 !== null && $cardLast4 !== '') {
            return self::cardBrandLabel($cardBrand).' •••• '.$cardLast4;
        }

        return match ($method) {
            'credit_card' => __('Cartão'),
            'mbway' => __('MB WAY'),
            'reference' => __('Multibanco'),
            default => '—',
        };
    }

    /** "visa" → "Visa", "amex" → "American Express"; desconhecida → "Cartão". */
    public static function cardBrandLabel(?string $brand): string
    {
        return match ($brand) {
            'visa' => 'Visa',
            'mastercard' => 'Mastercard',
            'amex' => 'American Express',
            'discover' => 'Discover',
            'diners' => 'Diners Club',
            'jcb' => 'JCB',
            'unionpay' => 'UnionPay',
            'cartes_bancaires' => 'Cartes Bancaires',
            default => __('Cartão'),
        };
    }
}
