<?php

namespace App\Support\DemoData;

/**
 * Dados de exemplo das páginas do Admin (ecrãs 6, 19, 22, 23 do Figma).
 * Temporário: Dashboard e Relatórios vêm do domínio Relatórios (Fase 9), e a Manutenção do domínio Equipamentos/Logística.
 */
class AdminDemo
{
    public static function dashboard(): array
    {
        return [
            'period' => 'Novembro 2026',
            'stats' => [
                ['label' => 'Receita total', 'value' => '€18.420', 'hint' => '12,4% vs. mês anterior', 'trend' => true],
                ['label' => 'Reservas ativas', 'value' => '24', 'hint' => '6 novas esta semana', 'trend' => true],
                ['label' => 'Equipamentos alugados hoje', 'value' => '37 / 250', 'hint' => '8 face a ontem', 'trend' => true],
                ['label' => 'Taxa de ocupação', 'value' => '68%', 'hint' => '5,2 p.p. este mês', 'trend' => true],
            ],
            'top_sales' => [
                ['name' => 'Painel LED Wall 3×2 m', 'value' => 4850.0],
                ['name' => 'Coluna Line Array 2000W', 'value' => 3960.0],
                ['name' => 'Kit Moving Head (4 un.)', 'value' => 2880.0],
                ['name' => 'Mesa de Mistura Digital', 'value' => 2140.0],
                ['name' => 'Palco Modular 4×3 m', 'value' => 1760.0],
            ],
            'most_rented' => [
                ['label' => 'Line Array', 'value' => 42],
                ['label' => 'LED Wall', 'value' => 37],
                ['label' => 'Moving Head', 'value' => 31],
                ['label' => 'Mesa Mix', 'value' => 28],
                ['label' => 'Palco', 'value' => 19],
                ['label' => 'Projetor', 'value' => 15],
            ],
            'recent' => [
                ['number' => '#0412', 'customer' => 'Produtora Atlântico Lda', 'equipment' => 'Painel LED Wall 3×2 m', 'dates' => '12–14 dez', 'status' => 'Pago', 'total' => 900.0],
                ['number' => '#0411', 'customer' => 'Ana Ribeiro', 'equipment' => 'Coluna Line Array ×2', 'dates' => '12–15 dez', 'status' => 'Pago', 'total' => 720.0],
                ['number' => '#0410', 'customer' => 'Eventos Ilha Azul', 'equipment' => 'Kit Moving Head (4 un.)', 'dates' => '20–21 dez', 'status' => 'Pendente', 'total' => 360.0],
                ['number' => '#0409', 'customer' => 'Associação Cultural Nordeste', 'equipment' => 'Mesa de Mistura Digital', 'dates' => '05–06 jan', 'status' => 'Em curso', 'total' => 190.0],
                ['number' => '#0408', 'customer' => 'Pedro Lima', 'equipment' => 'Palco Modular 4×3 m', 'dates' => '10–12 jan', 'status' => 'Pendente', 'total' => 630.0],
            ],
        ];
    }

    public static function maintenance(): array
    {
        return [
            'stats' => [
                ['label' => 'Em manutenção', 'value' => '17', 'hint' => 'equipamentos indisponíveis'],
                ['label' => 'Agendadas', 'value' => '6', 'hint' => 'próximos 30 dias'],
                ['label' => 'Avarias por resolver', 'value' => '4', 'hint' => 'registadas pelo Staff'],
                ['label' => 'Custo do mês', 'value' => '€1.240', 'hint' => 'reparações e revisões'],
            ],
            'items' => [
                ['id' => 1, 'equipment' => 'Máquina de Fumo 1500W', 'unit' => 'Unidade 3', 'type' => 'Corretiva', 'reason' => 'Avaria na bomba (#A031)', 'start' => '06 nov', 'due' => '12 nov', 'status' => 'Em curso'],
                ['id' => 2, 'equipment' => 'Painel LED Wall 3×2 m', 'unit' => 'Módulo 4', 'type' => 'Corretiva', 'reason' => 'Píxeis queimados (#A029)', 'start' => '02 nov', 'due' => '14 nov', 'status' => 'Em curso'],
                ['id' => 3, 'equipment' => 'Kit Moving Head (4 un.)', 'unit' => 'Unidade 2', 'type' => 'Corretiva', 'reason' => 'Motor pan avariado (#A033)', 'start' => '09 nov', 'due' => '18 nov', 'status' => 'Aguarda peça'],
                ['id' => 4, 'equipment' => 'Coluna Line Array 2000W', 'unit' => 'Unidade 3', 'type' => 'Preventiva', 'reason' => 'Revisão semestral', 'start' => '10 nov', 'due' => '11 nov', 'status' => 'Agendada'],
                ['id' => 5, 'equipment' => 'Mesa de Mistura Digital', 'unit' => 'Unidade 1', 'type' => 'Preventiva', 'reason' => 'Limpeza e calibração', 'start' => '20 nov', 'due' => '20 nov', 'status' => 'Agendada'],
            ],
        ];
    }

    public static function reports(): array
    {
        return [
            'stats' => [
                ['label' => 'Receita total', 'value' => '€96.220', 'hint' => '12,4% vs. período anterior', 'trend' => true],
                ['label' => 'Caução retida', 'value' => '€2.150', 'hint' => 'em 7 reservas ativas'],
                ['label' => 'Taxas de atraso', 'value' => '€216', 'hint' => '6 devoluções com atraso'],
                ['label' => 'Reembolsos', 'value' => '€640', 'hint' => '3 cancelamentos'],
            ],
            'monthly' => [
                ['label' => 'Abr', 'value' => 6.2], ['label' => 'Mai', 'value' => 7.8], ['label' => 'Jun', 'value' => 9.4],
                ['label' => 'Jul', 'value' => 12.1], ['label' => 'Ago', 'value' => 15.3], ['label' => 'Set', 'value' => 14.0],
                ['label' => 'Out', 'value' => 13.2], ['label' => 'Nov', 'value' => 18.4],
            ],
            'by_category' => [
                ['label' => 'Som', 'value' => 38], ['label' => 'Iluminação', 'value' => 27], ['label' => 'LED Wall', 'value' => 21],
                ['label' => 'Mobiliário', 'value' => 9], ['label' => 'Outros', 'value' => 5],
            ],
            'movements' => [
                ['date' => '09 nov', 'number' => '#0418', 'type' => 'Pagamento', 'method' => 'Cartão •••• 4242', 'value' => 2643.15],
                ['date' => '08 nov', 'number' => '#0417', 'type' => 'Pagamento', 'method' => 'MB WAY', 'value' => 540.0],
                ['date' => '07 nov', 'number' => '#0409', 'type' => 'Taxa de atraso', 'method' => 'Cartão •••• 1881', 'value' => 36.0],
                ['date' => '06 nov', 'number' => '#0330', 'type' => 'Reembolso', 'method' => 'Cartão •••• 4242', 'value' => -93.05],
                ['date' => '05 nov', 'number' => '#0398', 'type' => 'Caução devolvida', 'method' => 'Multibanco', 'value' => -200.0],
            ],
        ];
    }
}
