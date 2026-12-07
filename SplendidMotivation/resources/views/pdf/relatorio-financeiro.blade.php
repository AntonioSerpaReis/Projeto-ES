@php
    /** @var array $r RelatoriosFinanceirosService::build() */
    $k = $r['kpis'];
    $eur = fn ($v) => '€'.number_format((float) $v, 2, ',', '.');
    $months = ['01' => 'jan', '02' => 'fev', '03' => 'mar', '04' => 'abr', '05' => 'mai', '06' => 'jun', '07' => 'jul', '08' => 'ago', '09' => 'set', '10' => 'out', '11' => 'nov', '12' => 'dez'];
    $month = fn (string $ym) => $months[substr($ym, 5, 2)].' '.substr($ym, 0, 4);
    $maxMonth = max(array_column($r['monthly_revenue'], 'amount') ?: [0]);
    $maxEquipment = max(array_column($r['top_equipment_revenue'], 'revenue') ?: [0]);
    $tz = config('app.display_timezone');
@endphp
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <title>Relatório financeiro · Splendid Motivation</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 12px; margin: 18px 0 8px; text-transform: uppercase; letter-spacing: .5px; color: #444; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; }
        .kpis td { width: 25%; border: 1px solid #ddd; padding: 8px; vertical-align: top; }
        .kpis .value { font-size: 15px; font-weight: bold; margin: 3px 0; }
        .list td, .list th { padding: 4px 6px; border-bottom: 1px solid #eee; text-align: left; }
        .list th { font-size: 8px; text-transform: uppercase; color: #666; border-bottom: 1px solid #ccc; }
        .right { text-align: right !important; }
        .bar { background: #eee; height: 8px; }
        .bar div { background: #111; height: 8px; }
        .footer { margin-top: 18px; font-size: 8px; color: #888; }
    </style>
</head>
<body>
    <h1>Relatório financeiro</h1>
    <div class="muted">
        Splendid Motivation · {{ $r['period']['label'] }}@if ($r['period']['key'] !== 'custom') ({{ \Illuminate\Support\Carbon::parse($r['period']['from'])->format('d/m/Y') }} a {{ \Illuminate\Support\Carbon::parse($r['period']['to'])->format('d/m/Y') }})@endif
        · Equipamento: {{ $r['equipment']['name'] ?? 'todos' }}
    </div>

    <h2>Indicadores</h2>
    <table class="kpis">
        <tr>
            <td>Faturado<div class="value">{{ $eur($k['total_revenue']['amount']) }}</div>
                <span class="muted">@if($k['total_revenue']['growth_percentage'] !== null){{ number_format($k['total_revenue']['growth_percentage'], 1, ',', '') }}% vs. período anterior @else sem período anterior @endif</span></td>
            <td>Faturado este mês<div class="value">{{ $eur($k['revenue_this_month']['amount']) }}</div></td>
            <td>Maior encomenda<div class="value">{{ $eur($k['largest_order']['amount'] ?? 0) }}</div><span class="muted">{{ $k['largest_order']['order_reference'] ?? '—' }}</span></td>
            <td>Perdido em manutenções<div class="value">{{ $eur($k['maintenance_losses']['amount']) }}</div>
                <span class="muted">reparações {{ $eur($k['maintenance_losses']['repair_costs']) }} · aluguer {{ $eur($k['maintenance_losses']['lost_rentals']) }}</span></td>
        </tr>
        <tr>
            <td>Caução retida<div class="value">{{ $eur($k['retained_deposits']['amount']) }}</div><span class="muted">{{ $k['retained_deposits']['devolutions_count'] }} devoluções</span></td>
            <td>Taxas de atraso<div class="value">{{ $eur($k['late_fees']['amount']) }}</div><span class="muted">{{ $k['late_fees']['late_returns_count'] }} devoluções com atraso</span></td>
            <td>Danos cobrados<div class="value">{{ $eur($k['damage_fees']['amount']) }}</div><span class="muted">{{ $k['damage_fees']['damaged_items_count'] }} itens avariados</span></td>
            <td>Reembolsos<div class="value">{{ $eur($k['refunds']['amount']) }}</div><span class="muted">{{ $k['refunds']['cancellations_count'] }} cancelamentos</span></td>
        </tr>
    </table>

    <h2>Faturação mensal</h2>
    <table class="list">
        @foreach ($r['monthly_revenue'] as $m)
            <tr>
                <td style="width: 70px">{{ $month($m['month']) }}</td>
                <td><div class="bar"><div style="width: {{ $maxMonth > 0 ? round($m['amount'] * 100 / $maxMonth) : 0 }}%"></div></div></td>
                <td class="right" style="width: 90px">{{ $eur($m['amount']) }}</td>
            </tr>
        @endforeach
    </table>

    <table style="margin-top: 4px">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 10px">
                <h2>Faturação por categoria</h2>
                <table class="list">
                    @forelse ($r['category_revenue_share'] as $c)
                        <tr><td>{{ $c['category_name'] }}</td><td class="right">{{ number_format($c['percentage'], 1, ',', '') }}%</td><td class="right">{{ $eur($c['amount']) }}</td></tr>
                    @empty
                        <tr><td class="muted">Sem faturação no período.</td></tr>
                    @endforelse
                </table>
            </td>
            <td style="width: 50%; vertical-align: top; padding-left: 10px">
                <h2>Equipamentos que mais faturaram</h2>
                <table class="list">
                    @forelse ($r['top_equipment_revenue'] as $i => $e)
                        <tr>
                            <td>{{ $i + 1 }}. {{ $e['equipment_name'] }}<div class="bar"><div style="width: {{ $maxEquipment > 0 ? round($e['revenue'] * 100 / $maxEquipment) : 0 }}%"></div></div></td>
                            <td class="right" style="width: 80px">{{ $eur($e['revenue']) }}</td>
                        </tr>
                    @empty
                        <tr><td class="muted">Sem alugueres no período.</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>

    <h2>Movimentos</h2>
    <table class="list">
        <tr><th>Data</th><th>Encomenda</th><th>Tipo</th><th>Método</th><th class="right">Valor</th></tr>
        @forelse ($r['recent_movements'] as $m)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($m['date'])->setTimezone($tz)->format('d/m/Y H:i') }}</td>
                <td>{{ $m['order_reference'] }}</td>
                <td>{{ $m['type_label'] }}</td>
                <td>{{ $m['method_label'] }}</td>
                <td class="right">{{ $m['amount'] >= 0 ? '+' : '−' }}{{ $eur(abs($m['amount'])) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Sem movimentos no período.</td></tr>
        @endforelse
    </table>

    <p class="footer">
        Faturado = aluguer pago das encomendas não canceladas + taxas de atraso e danos. A caução não é receita.
        Gerado a {{ now($tz)->format('d/m/Y H:i') }}.
    </p>
</body>
</html>
