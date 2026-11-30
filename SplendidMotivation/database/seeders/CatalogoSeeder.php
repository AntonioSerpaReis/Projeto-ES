<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Equipment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

/**
 * Catálogo base de desenvolvimento, com os textos do mockup Figma (ecrãs 1, 4 e 11).
 * Nas `specs`, os 3 primeiros valores simples formam o resumo do cartão ("Ativa · 2 vias · Bluetooth")
 * e a chave `Incluído` (lista) aparece em "Incluído no aluguer".
 */
class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        $categories = collect([
            ['som', 'Som', 'Colunas, mesas de mistura e microfones para eventos de todas as dimensões.'],
            ['iluminacao', 'Iluminação', 'Moving heads, barras LED e iluminação de ambiente.'],
            ['led-wall', 'LED Wall', 'Painéis LED para palcos, conferências e eventos ao ar livre.'],
            ['audiovisual', 'Audiovisual', 'Projetores, ecrãs e equipamento de vídeo.'],
            ['mobiliario', 'Mobiliário', 'Palcos, mesas, cadeiras e balcões para eventos.'],
            ['decoracao', 'Decoração', 'Elementos decorativos e cenografia.'],
            ['efeitos', 'Efeitos', 'Máquinas de fumo, confettis e efeitos especiais.'],
        ])->mapWithKeys(fn ($c) => [$c[0] => Category::updateOrCreate(
            ['slug' => $c[0]],
            ['name' => $c[1], 'description' => $c[2], 'is_visible' => true],
        )]);

        foreach ($this->equipment() as $item) {
            Equipment::updateOrCreate(['slug' => $item['slug']], [
                ...Arr::except($item, ['category']),
                'category_id' => $categories[$item['category']]->id,
                'is_active' => true,
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function equipment(): array
    {
        $rows = [
            [
                'slug' => 'coluna-line-array-2000w', 'name' => 'Coluna Line Array 2000W', 'category' => 'som',
                'reference' => 'REF LA-2000', 'daily_rate' => 120, 'security_deposit' => 150, 'stock_total' => 6,
                'dimensions' => '380 × 620 × 450 mm', 'weight' => 28,
                'description' => "Sistema de som ativo de 2 vias, ideal para festivais locais, concertos e eventos de pequena e média dimensão. Leve, fácil de montar e com ligação Bluetooth.\n\n"
                    ."A Coluna Line Array 2000W é um sistema de som ativo de 2 vias pensado para festivais locais, concertos, conferências e festas privadas. Oferece cobertura sonora uniforme e graves definidos, com um peso reduzido que facilita o transporte e a montagem.\n\n"
                    .'Inclui amplificação integrada, ligação Bluetooth 5.0 para música ambiente e entradas XLR e Jack para mesas de mistura e microfones.',
                'specs' => [
                    'Tipo' => 'Ativa',
                    'Vias' => '2 vias',
                    'Conectividade' => 'Bluetooth',
                    'Potência (RMS)' => '2000 W',
                    'Resposta em frequência' => '45 Hz – 20 kHz',
                    'SPL máximo' => '130 dB',
                    'Ligações' => 'XLR · Jack · Bluetooth 5.0',
                    'Alimentação' => '230 V · 50 Hz',
                    'Incluído' => ['Cabo de alimentação (5 m)', 'Cabo XLR (5 m)', 'Tripé / suporte de chão', 'Saco de transporte acolchoado'],
                ],
            ],
            ['slug' => 'mesa-de-mistura-digital', 'name' => 'Mesa de Mistura Digital', 'category' => 'som', 'reference' => 'REF MX-32', 'daily_rate' => 95, 'security_deposit' => 100, 'stock_total' => 2,
                'specs' => ['Canais' => '32 canais', 'Ligação' => 'USB', 'Processamento' => 'Efeitos']],
            ['slug' => 'kit-microfones-sem-fios', 'name' => 'Kit Microfones Sem Fios (4 un.)', 'category' => 'som', 'reference' => 'REF MIC-4', 'daily_rate' => 60, 'security_deposit' => 80, 'stock_total' => 6,
                'specs' => ['Frequência' => 'UHF', 'Tipo' => 'Handheld', 'Inclui' => 'Recetor']],
            ['slug' => 'kit-moving-head', 'name' => 'Kit Moving Head (4 un.)', 'category' => 'iluminacao', 'reference' => 'REF MH-250', 'daily_rate' => 180, 'security_deposit' => 150, 'stock_total' => 3,
                'specs' => ['Fonte' => 'LED 250W', 'Controlo' => 'DMX', 'Gobos' => 'Efeitos']],
            ['slug' => 'barra-led-par', 'name' => 'Barra LED Par 18×10W', 'category' => 'iluminacao', 'reference' => 'REF PAR-18', 'daily_rate' => 45, 'security_deposit' => 50, 'stock_total' => 10,
                'specs' => ['Cor' => 'RGBW', 'Controlo' => 'DMX', 'Ligação' => 'Wireless']],
            ['slug' => 'painel-led-wall-3x2', 'name' => 'Painel LED Wall 3×2 m', 'category' => 'led-wall', 'reference' => 'REF LED-32', 'daily_rate' => 450, 'security_deposit' => 300, 'stock_total' => 2,
                'specs' => ['Pixel pitch' => 'P3.9', 'Utilização' => 'Interior/Exterior']],
            ['slug' => 'projetor-laser-8000', 'name' => 'Projetor Laser 8000 lm', 'category' => 'audiovisual', 'reference' => 'REF PJ-8000', 'daily_rate' => 140, 'security_deposit' => 200, 'stock_total' => 3,
                'specs' => ['Resolução' => 'Full HD', 'Lente' => 'Lente zoom']],
            ['slug' => 'maquina-de-fumo-1500w', 'name' => 'Máquina de Fumo 1500W', 'category' => 'efeitos', 'reference' => 'REF FX-1500', 'daily_rate' => 35, 'security_deposit' => 50, 'stock_total' => 3,
                'specs' => ['Controlo' => 'DMX', 'Comando' => 'Comando sem fios']],
            ['slug' => 'palco-modular-4x3', 'name' => 'Palco Modular 4×3 m', 'category' => 'mobiliario', 'reference' => 'REF PL-43', 'daily_rate' => 210, 'security_deposit' => 200, 'stock_total' => 2,
                'specs' => ['Material' => 'Alumínio', 'Altura' => 'Altura ajustável']],
        ];

        return array_map(fn (array $row) => $row + ['description' => null, 'dimensions' => null, 'weight' => null], $rows);
    }
}
