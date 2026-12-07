<?php

namespace App\Services\Relatorios;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * Exportações do relatório financeiro: CSV para o Excel e PDF (dompdf, A4).
 */
class ExportacaoService
{
    /** Nome do ficheiro: relatorio_financeiro_AAAA-MM-DD_AAAA-MM-DD[_equipamento-N].ext */
    public static function filename(array $report, string $extension): string
    {
        $equipment = $report['equipment'] ? '_equipamento-'.$report['equipment']['id'] : '';

        return "relatorio_financeiro_{$report['period']['from']}_{$report['period']['to']}{$equipment}.{$extension}";
    }

    /**
     * CSV com `;` e vírgula decimal (Excel em pt-PT), UTF-8 com BOM para os acentos.
     *
     * @param  array<string, mixed>  $report  RelatoriosFinanceirosService::build()
     */
    public function csv(array $report): string
    {
        $k = $report['kpis'];
        $rows = [
            ['Relatório financeiro', $report['period']['label'], $report['period']['from'].' a '.$report['period']['to']],
            ['Equipamento', $report['equipment']['name'] ?? 'Todos'],
            [],
            ['Indicador', 'Valor (€)', 'Detalhe'],
            ['Faturado', self::n($k['total_revenue']['amount']), $k['total_revenue']['growth_percentage'] === null ? '' : self::n($k['total_revenue']['growth_percentage']).'% vs. período anterior'],
            ['Faturado este mês', self::n($k['revenue_this_month']['amount']), ''],
            ['Maior encomenda', self::n($k['largest_order']['amount'] ?? 0), $k['largest_order']['order_reference'] ?? ''],
            ['Perdido em manutenções', self::n($k['maintenance_losses']['amount']), 'reparações '.self::n($k['maintenance_losses']['repair_costs']).' + aluguer perdido '.self::n($k['maintenance_losses']['lost_rentals'])],
            ['Caução retida', self::n($k['retained_deposits']['amount']), $k['retained_deposits']['devolutions_count'].' devoluções'],
            ['Taxas de atraso', self::n($k['late_fees']['amount']), $k['late_fees']['late_returns_count'].' devoluções com atraso'],
            ['Danos cobrados', self::n($k['damage_fees']['amount']), $k['damage_fees']['damaged_items_count'].' itens avariados'],
            ['Reembolsos', self::n($k['refunds']['amount']), $k['refunds']['cancellations_count'].' cancelamentos'],
            [],
            ['Mês', 'Faturado (€)'],
            ...array_map(fn ($m) => [$m['month'], self::n($m['amount'])], $report['monthly_revenue']),
            [],
            ['Data', 'Encomenda', 'Tipo', 'Método', 'Estado', 'Valor (€)'],
            ...array_map(fn ($m) => [
                Carbon::parse($m['date'])->setTimezone((string) config('app.display_timezone'))->format('d/m/Y H:i'),
                $m['order_reference'],
                $m['type_label'],
                $m['method_label'],
                match ($m['status']) {
                    'pending' => 'Pendente',
                    'completed' => 'Concluído',
                    'refunded' => 'Devolvido',
                    default => 'Falhado',
                },
                self::n($m['amount']),
            ], $report['recent_movements']),
        ];

        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row, ';', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return "\u{FEFF}".$csv;
    }

    private static function n(float|int $value): string
    {
        return number_format((float) $value, 2, ',', '');
    }

    /**
     * PDF (A4 vertical) a partir de resources/views/pdf/relatorio-financeiro.blade.php.
     *
     * @param  array<string, mixed>  $report  RelatoriosFinanceirosService::build()
     */
    public function pdf(array $report): string
    {
        return Pdf::loadView('pdf.relatorio-financeiro', ['r' => $report])->setPaper('a4')->output();
    }
}
