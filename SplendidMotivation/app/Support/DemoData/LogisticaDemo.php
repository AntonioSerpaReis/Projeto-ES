<?php

namespace App\Support\DemoData;

/**
 * Dados de exemplo do domínio Logística (ecrãs 25, 26, 27, 29, 30 do Figma).
 * Temporário: substituído pelos Services de Logística (Fase 7). RGPD: a morada de entrega
 * só é enviada ao Staff (estas páginas estão protegidas com role:staff,admin).
 */
class LogisticaDemo
{
    public static function today(): array
    {
        return [
            'date' => '2026-11-09',
            'stats' => [
                ['label' => 'Levantamentos hoje', 'value' => '4', 'hint' => '1 já concluído'],
                ['label' => 'Devoluções hoje', 'value' => '3', 'hint' => '1 em atraso'],
                ['label' => 'Em atraso', 'value' => '1', 'hint' => 'taxa de atraso aplicável'],
                ['label' => 'Avarias registadas', 'value' => '4', 'hint' => 'este mês'],
            ],
            'pickups' => [
                ['id' => 421, 'number' => '#0421', 'customer' => 'Produtora Atlântico Lda', 'equipment' => 'Painel LED Wall 3×2 m ×1', 'time' => '09:00', 'status' => 'picked_up'],
                ['id' => 424, 'number' => '#0424', 'customer' => 'Ana Ribeiro', 'equipment' => 'Coluna Line Array 2000W ×2', 'time' => '10:30', 'status' => 'to_pick_up'],
                ['id' => 425, 'number' => '#0425', 'customer' => 'Eventos Ilha Azul', 'equipment' => 'Kit Moving Head (4 un.) ×1', 'time' => '14:00', 'status' => 'to_pick_up'],
                ['id' => 426, 'number' => '#0426', 'customer' => 'Pedro Lima', 'equipment' => 'Palco Modular 4×3 m ×1', 'time' => '16:00', 'status' => 'to_pick_up'],
            ],
            'returns' => [
                ['id' => 388, 'number' => '#0388', 'customer' => 'Associação Cultural Nordeste', 'equipment' => 'Mesa de Mistura + Microfones', 'time' => '08 nov', 'status' => 'late'],
                ['id' => 391, 'number' => '#0391', 'customer' => 'João Silva', 'equipment' => 'Kit Moving Head + Barra LED', 'time' => '18:00', 'status' => 'to_return'],
                ['id' => 390, 'number' => '#0390', 'customer' => 'Carla Mendes', 'equipment' => 'Projetor Laser 8000 lm ×1', 'time' => '17:00', 'status' => 'to_return'],
            ],
        ];
    }

    public static function pickup(int $id): array
    {
        return [
            'id' => $id,
            'number' => sprintf('#%04d', $id),
            'customer' => 'Ana Ribeiro',
            'phone' => '+351 913 222 111',
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-15',
            'time' => '10:30',
            'status' => 'Por levantar',
            'payment' => 'Pago online',
            'deposit' => 300.0,
            'items' => [
                ['name' => 'Coluna Line Array 2000W', 'detail' => '2 un. · séries LA-0031, LA-0034'],
                ['name' => 'Cabos e acessórios', 'detail' => 'Alimentação, XLR 5 m, tripé, saco'],
            ],
        ];
    }

    public static function devolution(int $id): array
    {
        return [
            'id' => $id,
            'number' => sprintf('#%04d', $id),
            'customer' => 'Associação Cultural Nordeste',
            'due' => '2026-11-08',
            'due_time' => '18:00',
            'late_days' => 1,
            'late_fee_per_day' => 36.0,
            'deposit' => 150.0,
            'card' => 'cartão •••• 1881',
            'items' => [
                ['key' => 'mx', 'name' => 'Mesa de Mistura Digital', 'detail' => '1 un. · série MX-0012', 'damaged' => false],
                ['key' => 'mk', 'name' => 'Kit Microfones Sem Fios (4 un.)', 'detail' => '1 kit · série MK-0007', 'damaged' => true],
            ],
            'damage_types' => ['Microfone sem sinal', 'Dano físico', 'Peça em falta', 'Não liga', 'Outro'],
            'severities' => ['Baixa', 'Média', 'Alta'],
        ];
    }

    public static function deliveries(): array
    {
        return [
            'date' => '2026-12-12',
            'stats' => [
                ['label' => 'Entregas hoje', 'value' => '3', 'hint' => '1 em rota'],
                ['label' => 'Recolhas hoje', 'value' => '2', 'hint' => 'após os eventos'],
                ['label' => 'Próximos 7 dias', 'value' => '9', 'hint' => '4 entregas novas'],
                ['label' => 'Distância hoje', 'value' => '38 km', 'hint' => '~1h25 de condução'],
            ],
            'stops' => [
                ['id' => 418, 'order' => 1, 'window' => '09:00 – 11:00', 'type' => 'Entrega', 'status' => 'Em rota', 'number' => '#0418', 'customer' => 'João Silva', 'place' => 'Parque Urbano, Ponta Delgada', 'equipment' => 'Coluna Line Array ×2 · Painel LED · Mesa de Mistura'],
                ['id' => 431, 'order' => 2, 'window' => '11:30 – 12:30', 'type' => 'Entrega', 'status' => 'Agendada', 'number' => '#0431', 'customer' => 'Eventos Ilha Azul', 'place' => 'Largo do Município, Lagoa', 'equipment' => 'Kit Moving Head (4 un.)'],
                ['id' => 405, 'order' => 3, 'window' => '14:00 – 15:00', 'type' => 'Recolha', 'status' => 'Agendada', 'number' => '#0405', 'customer' => 'Produtora Atlântico Lda', 'place' => 'Ribeira Grande', 'equipment' => 'Palco Modular 4×3 m'],
                ['id' => 433, 'order' => 4, 'window' => '16:00 – 17:00', 'type' => 'Entrega', 'status' => 'Agendada', 'number' => '#0433', 'customer' => 'Ana Ribeiro', 'place' => 'Fajã de Baixo', 'equipment' => 'Coluna Line Array ×2'],
                ['id' => 410, 'order' => 5, 'window' => '18:00 – 19:00', 'type' => 'Recolha', 'status' => 'Agendada', 'number' => '#0410', 'customer' => 'Pedro Lima', 'place' => 'Ponta Delgada', 'equipment' => 'Projetor Laser 8000 lm'],
            ],
            'route' => '5 paragens · 38 km · ~1h25 de condução · calculada pelo OpenRouteService',
            'upcoming' => [
                ['day' => '13 dez', 'summary' => '2 entregas · 1 recolha'],
                ['day' => '14 dez', 'summary' => '1 entrega'],
                ['day' => '15 dez', 'summary' => '3 recolhas'],
            ],
        ];
    }

    public static function delivery(int $id): array
    {
        return [
            'id' => $id,
            'number' => sprintf('#%04d', $id),
            'customer' => 'João Silva',
            'phone' => '+351 912 345 678',
            'note' => 'Nota: entrada pelo portão norte, perto do palco principal.',
            'stop' => 'Paragem 1 de 5 · janela 09:00–11:00 · Parque Urbano, Ponta Delgada',
            'status' => 'Em rota',
            'eta' => ['minutes' => '14 min', 'detail' => '6,2 km · chegada às 09:24'],
            'items' => [
                ['name' => 'Coluna Line Array 2000W ×2', 'checked' => true],
                ['name' => 'Painel LED Wall 3×2 m ×1', 'checked' => true],
                ['name' => 'Mesa de Mistura Digital ×1', 'checked' => false],
                ['name' => 'Cabos e acessórios', 'checked' => false],
            ],
            'directions' => [
                ['icon' => 'up', 'text' => 'Sair da sede pela Rua Exemplo', 'distance' => '350 m'],
                ['icon' => 'right', 'text' => 'Virar à direita na Av. Infante D. Henrique', 'distance' => '2,1 km'],
                ['icon' => 'right', 'text' => 'Na rotunda, sair na 2.ª saída para a Rua de Lisboa', 'distance' => '2,9 km'],
                ['icon' => 'flag', 'text' => 'Destino à direita: Parque Urbano (entrada norte)', 'distance' => '850 m'],
            ],
        ];
    }
}
