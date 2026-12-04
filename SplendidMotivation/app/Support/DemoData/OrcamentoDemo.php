<?php

namespace App\Support\DemoData;

/**
 * Conversa de exemplo do Assistente de orçamento (ecrã 28, Figma 54:1671).
 * Temporário: substituído pelo LlmClient com tool calling sobre o catálogo (Fase 8).
 */
class OrcamentoDemo
{
    public static function conversation(): array
    {
        return [
            ['from' => 'assistant', 'text' => 'Olá! Conta-me sobre o teu evento: tipo, número de pessoas, local (interior ou exterior), data e duração.'],
            ['from' => 'user', 'text' => 'É um concerto ao ar livre para cerca de 300 pessoas em Ponta Delgada, dia 12 de dezembro, das 18h às 24h.'],
            ['from' => 'assistant', 'text' => 'Perfeito. Vai haver bandas ao vivo ou só DJ? E precisas de palco?'],
            ['from' => 'user', 'text' => 'Duas bandas ao vivo e sim, precisamos de palco.'],
            ['from' => 'assistant', 'text' => 'Com base nisso, recomendo este conjunto. Está tudo disponível a 12 de dezembro:', 'proposal' => true],
        ];
    }

    public static function proposal(): array
    {
        $items = [
            ['slug' => 'coluna-line-array-2000w', 'name' => 'Coluna Line Array 2000W', 'quantity' => 4, 'daily_rate' => 120.0],
            ['slug' => 'mesa-de-mistura-digital', 'name' => 'Mesa de Mistura Digital', 'quantity' => 1, 'daily_rate' => 95.0],
            ['slug' => 'kit-microfones-sem-fios', 'name' => 'Kit Microfones Sem Fios (4 un.)', 'quantity' => 2, 'daily_rate' => 60.0],
            ['slug' => 'kit-moving-head', 'name' => 'Kit Moving Head (4 un.)', 'quantity' => 2, 'daily_rate' => 180.0],
            ['slug' => 'palco-modular-4x3', 'name' => 'Palco Modular 4×3 m', 'quantity' => 1, 'daily_rate' => 210.0],
        ];
        $subtotal = array_sum(array_map(fn ($i) => $i['quantity'] * $i['daily_rate'], $items));
        $vat = round($subtotal * (float) config('pagamentos.checkout.tax_rate') / 100, 2);

        return [
            'tags' => ['Concerto', '300 pessoas', 'Exterior', '12 dez', '6 horas'],
            'items' => $items,
            'units' => array_sum(array_column($items, 'quantity')),
            'note' => 'Para 300 pessoas ao ar livre, 4 colunas garantem cobertura uniforme. O palco de 4×3 m acomoda uma banda de 5 elementos.',
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => $subtotal + $vat,
            'suggestions' => ['Adicionar iluminação de palco', 'Reduzir orçamento', 'Incluir entrega e montagem'],
        ];
    }
}
