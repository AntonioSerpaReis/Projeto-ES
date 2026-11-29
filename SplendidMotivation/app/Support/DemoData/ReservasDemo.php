<?php

namespace App\Support\DemoData;

/**
 * Dados de exemplo dos domínios Reservas e Pagamentos (textos do mockup Figma, ecrãs 5, 7, 12–15, 17).
 *
 * Temporário: substituído pelos Services de Reservas (Fase 4) e Pagamentos (Fase 5).
 * Os totais seguem a regra do negócio: daily_rate × dias × quantidade (calculado aqui, no servidor).
 */
class ReservasDemo
{
    public const VAT_RATE = 0.23;

    public static function cart(): array
    {
        $items = [
            self::line(1, 'coluna-line-array-2000w', 'Coluna Line Array 2000W', 'Ativa · 2 vias · Bluetooth', 120, 2, '2026-12-12', '2026-12-15', 150),
            self::line(2, 'painel-led-wall-3x2', 'Painel LED Wall 3×2 m', 'P3.9 · Interior/Exterior', 450, 1, '2026-12-12', '2026-12-14', 0),
            self::line(3, 'mesa-de-mistura-digital', 'Mesa de Mistura Digital', '32 canais · USB · Efeitos', 95, 1, '2026-12-12', '2026-12-15', 0),
        ];

        return ['items' => $items, 'totals' => self::totals($items)];
    }

    /** Encomenda paga #0418 (ecrãs 14 e 15). */
    public static function order(): array
    {
        $cart = self::cart();

        return [
            'id' => 418,
            'number' => '#0418',
            'invoice_number' => 'FT 2026/0418',
            'issued_at' => '2026-11-02',
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-15',
            'payment_method' => 'Cartão •••• 4242',
            'status' => 'confirmed',
            'customer' => [
                'name' => 'João Silva',
                'nif' => '123 456 789',
                'address' => 'Rua Exemplo 12, 2.º Esq., 9500-000 Ponta Delgada',
                'email' => 'joao.silva@exemplo.pt',
            ],
            'items' => $cart['items'],
            'totals' => $cart['totals'],
        ];
    }

    /** Histórico de reservas (ecrã 7). */
    public static function history(): array
    {
        $item = fn (string $name, int $qty, int $days) => ['name' => $name, 'quantity' => $qty, 'days' => $days];

        return [
            [
                'id' => 418, 'number' => '#0418', 'placed_at' => '2026-11-02', 'status' => 'confirmed',
                'start_date' => '2026-12-12', 'end_date' => '2026-12-15',
                'deposit' => 300.0, 'deposit_status' => 'Retida até à devolução', 'total' => 2643.15,
                'items' => [$item('Coluna Line Array 2000W', 2, 3), $item('Painel LED Wall 3×2 m', 1, 2), $item('Mesa de Mistura Digital', 1, 3)],
            ],
            [
                'id' => 391, 'number' => '#0391', 'placed_at' => '2026-10-28', 'status' => 'in_progress',
                'start_date' => '2026-11-08', 'end_date' => '2026-11-10',
                'deposit' => 150.0, 'deposit_status' => 'Retida até à devolução', 'total' => 980.25,
                'items' => [$item('Kit Moving Head (4 un.)', 1, 3), $item('Barra LED Par 18×10W', 1, 3)],
            ],
            [
                'id' => 367, 'number' => '#0367', 'placed_at' => '2026-09-05', 'status' => 'completed',
                'start_date' => '2026-09-14', 'end_date' => '2026-09-16',
                'deposit' => 200.0, 'deposit_status' => 'Devolvida', 'total' => 974.90,
                'items' => [$item('Palco Modular 4×3 m', 1, 3)],
            ],
            [
                'id' => 352, 'number' => '#0352', 'placed_at' => '2026-07-10', 'status' => 'completed',
                'start_date' => '2026-07-20', 'end_date' => '2026-07-21',
                'deposit' => 100.0, 'deposit_status' => 'Devolvida', 'total' => 592.00,
                'items' => [$item('Projetor Laser 8000 lm', 1, 2), $item('Kit Microfones Sem Fios (4 un.)', 1, 2)],
            ],
            [
                'id' => 330, 'number' => '#0330', 'placed_at' => '2026-06-01', 'status' => 'cancelled',
                'start_date' => '2026-06-05', 'end_date' => '2026-06-05',
                'deposit' => 50.0, 'deposit_status' => 'Reembolsada', 'total' => 93.05,
                'items' => [$item('Máquina de Fumo 1500W', 1, 1)],
            ],
        ];
    }

    /** Resumo do topo do histórico (12 reservas no total, como no mockup). */
    public static function historyStats(): array
    {
        return ['total' => 12, 'active' => 2, 'completed' => 9, 'cancelled' => 1, 'invested' => 6340.0];
    }

    public static function totals(array $items): array
    {
        $subtotal = array_sum(array_column($items, 'subtotal'));
        $deposit = array_sum(array_column($items, 'deposit'));
        $vat = round($subtotal * self::VAT_RATE, 2);

        return [
            'subtotal' => $subtotal,
            'deposit' => $deposit,
            'vat' => $vat,
            'total' => round($subtotal + $deposit + $vat, 2),
        ];
    }

    private static function line(int $id, string $slug, string $name, string $summary, float $rate, int $qty, string $start, string $end, float $depositPerUnit): array
    {
        $days = (int) (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days;

        return [
            'id' => $id,
            'slug' => $slug,
            'name' => $name,
            'summary' => $summary,
            'daily_rate' => $rate,
            'quantity' => $qty,
            'start_date' => $start,
            'end_date' => $end,
            'days' => $days,
            'subtotal' => $rate * $days * $qty,
            'deposit' => $depositPerUnit * $qty,
        ];
    }
}
