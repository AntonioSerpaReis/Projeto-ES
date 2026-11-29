<?php

namespace App\Support\DemoData;

/**
 * Dados de exemplo do domínio Equipamentos (textos do mockup Figma, ecrãs 4 e 11).
 *
 * Temporário: enquanto a API de equipamentos (Fase 2) não existe, os controllers Web passam
 * estes dados às páginas. Quando o EquipmentService existir, só os controllers mudam;
 * o formato das props mantém-se (igual ao contrato equipamentosopenapi_1.yaml).
 */
class EquipamentosDemo
{
    public static function categories(): array
    {
        return [
            ['id' => 1, 'slug' => 'som', 'name' => 'Som'],
            ['id' => 2, 'slug' => 'iluminacao', 'name' => 'Iluminação'],
            ['id' => 3, 'slug' => 'led-wall', 'name' => 'LED Wall'],
            ['id' => 4, 'slug' => 'audiovisual', 'name' => 'Audiovisual'],
            ['id' => 5, 'slug' => 'mobiliario', 'name' => 'Mobiliário'],
            ['id' => 6, 'slug' => 'decoracao', 'name' => 'Decoração'],
            ['id' => 7, 'slug' => 'efeitos', 'name' => 'Efeitos'],
        ];
    }

    public static function equipment(): array
    {
        $rows = [
            [1, 'coluna-line-array-2000w', 'Coluna Line Array 2000W', 'som', 'Ativa · 2 vias · Bluetooth', 120, 4, true, 23],
            [2, 'mesa-de-mistura-digital', 'Mesa de Mistura Digital', 'som', '32 canais · USB · Efeitos', 95, 2, true, 21],
            [3, 'kit-microfones-sem-fios', 'Kit Microfones Sem Fios (4 un.)', 'som', 'UHF · Handheld · Recetor', 60, 6, true, 19],
            [4, 'kit-moving-head', 'Kit Moving Head (4 un.)', 'iluminacao', 'LED 250W · DMX · Efeitos', 180, 3, true, 17],
            [5, 'barra-led-par', 'Barra LED Par 18×10W', 'iluminacao', 'RGBW · DMX · Wireless', 45, 10, true, 15],
            [6, 'painel-led-wall-3x2', 'Painel LED Wall 3×2 m', 'led-wall', 'P3.9 · Interior/Exterior', 450, 2, true, 12],
            [7, 'projetor-laser-8000', 'Projetor Laser 8000 lm', 'audiovisual', 'Full HD · Lente zoom', 140, 3, true, 10],
            [8, 'maquina-de-fumo-1500w', 'Máquina de Fumo 1500W', 'efeitos', 'DMX · Comando sem fios', 35, 0, false, 8],
            [9, 'palco-modular-4x3', 'Palco Modular 4×3 m', 'mobiliario', 'Alumínio · Altura ajustável', 210, 2, true, 6],
        ];

        $categories = collect(self::categories())->keyBy('slug');

        return array_map(fn ($r) => [
            'id' => $r[0],
            'slug' => $r[1],
            'name' => $r[2],
            'category' => $categories[$r[3]]['name'],
            'category_slug' => $r[3],
            'summary' => $r[4],
            'daily_rate' => (float) $r[5],
            'stock_available' => $r[6],
            'available' => $r[7],
            'rentals_count' => $r[8],
            'image_url' => null,
        ], $rows);
    }

    public static function find(string $slug): ?array
    {
        $item = collect(self::equipment())->firstWhere('slug', $slug);

        if ($item === null) {
            return null;
        }

        // Detalhe (ecrã 11): os textos do mockup são os da Coluna Line Array; servem de exemplo para todos.
        return $item + [
            'rating' => 4.8,
            'deposit' => 150.0,
            'description' => 'Sistema de som ativo de 2 vias, ideal para festivais locais, concertos e eventos de pequena e média dimensão. Leve, fácil de montar e com ligação Bluetooth.',
            'long_description' => [
                'A Coluna Line Array 2000W é um sistema de som ativo de 2 vias pensado para festivais locais, concertos, conferências e festas privadas. Oferece cobertura sonora uniforme e graves definidos, com um peso reduzido que facilita o transporte e a montagem.',
                'Inclui amplificação integrada, ligação Bluetooth 5.0 para música ambiente e entradas XLR e Jack para mesas de mistura e microfones.',
            ],
            'highlights' => [
                ['label' => 'Dimensões', 'value' => '380 × 620 × 450 mm'],
                ['label' => 'Peso', 'value' => '28 kg'],
                ['label' => 'Potência', 'value' => '2000 W RMS'],
            ],
            'specs' => [
                ['label' => 'Potência (RMS)', 'value' => '2000 W'],
                ['label' => 'Resposta em frequência', 'value' => '45 Hz – 20 kHz'],
                ['label' => 'SPL máximo', 'value' => '130 dB'],
                ['label' => 'Dimensões (L × A × P)', 'value' => '380 × 620 × 450 mm'],
                ['label' => 'Peso', 'value' => '28 kg'],
                ['label' => 'Ligações', 'value' => 'XLR · Jack · Bluetooth 5.0'],
                ['label' => 'Alimentação', 'value' => '230 V · 50 Hz'],
            ],
            'included' => [
                'Cabo de alimentação (5 m)',
                'Cabo XLR (5 m)',
                'Tripé / suporte de chão',
                'Saco de transporte acolchoado',
            ],
            'conditions' => [
                ['title' => 'Levantamento e devolução', 'text' => 'Levantamento na sede ou entrega no local, mediante orçamento. Devolução até às 18h00 do último dia.'],
                ['title' => 'Caução', 'text' => 'Caução reembolsável de €150 por unidade, devolvida após verificação do equipamento.'],
                ['title' => 'Cancelamento', 'text' => 'Cancelamento gratuito até 48 horas antes do início do aluguer.'],
                ['title' => 'Responsabilidade', 'text' => 'Danos ou perdas durante o aluguer são da responsabilidade do cliente.'],
            ],
            // Dias já reservados (calendário de disponibilidade).
            'booked_dates' => ['2026-12-05', '2026-12-06', '2026-12-19', '2026-12-20', '2026-12-21'],
        ];
    }

    /** Relacionados: outros equipamentos (os 3 primeiros disponíveis que não são este). */
    public static function related(string $slug): array
    {
        return array_values(array_slice(
            array_filter(self::equipment(), fn ($e) => $e['slug'] !== $slug && $e['available']),
            0,
            3,
        ));
    }
}
