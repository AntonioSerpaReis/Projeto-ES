@php
    /** @var array $f FaturaDocumentoService::build() */
    $eur = fn ($v) => '€'.number_format((float) $v, 2, ',', '.');
    $t = $f['totals'];
    $cancelled = $f['status'] === 'cancelled';
    $date = \Illuminate\Support\Carbon::parse($f['issued_at'])->format('d/m/Y');
@endphp
<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <title>Fatura {{ $f['invoice_number'] }}</title>
    <style>
        @page { margin: 36px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; }
        .muted { color: #666; }
        .label { font-size: 8px; font-weight: bold; letter-spacing: .6px; color: #666; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; }
        .brand { font-size: 14px; font-weight: bold; letter-spacing: 2px; }
        .title { font-size: 22px; font-weight: bold; text-align: right; }
        .badge { display: inline-block; margin-top: 4px; padding: 2px 8px; border-radius: 8px; font-size: 8px; font-weight: bold; }
        .paid { background: #111; color: #fff; }
        .void { border: 1px solid #999; color: #666; }
        .parties { margin-top: 22px; border-top: 1px solid #ddd; padding-top: 16px; }
        .parties td { width: 50%; vertical-align: top; line-height: 1.5; }
        .items { margin-top: 22px; }
        .items th { background: #f2f2f2; font-size: 8px; letter-spacing: .5px; color: #555; padding: 7px 8px; text-align: right; }
        .items th:first-child, .items td:first-child { text-align: left; }
        .items td { padding: 8px; border-bottom: 1px solid #e5e5e5; text-align: right; }
        .totals { width: 260px; margin: 16px 0 0 auto; }
        .totals td { padding: 4px 0; }
        .totals .grand td { border-top: 1px solid #ccc; padding-top: 8px; font-size: 13px; font-weight: bold; }
        .void-note { margin-top: 14px; padding: 8px 10px; border: 1px solid #999; color: #444; }
        .watermark { position: fixed; top: 300px; left: 0; right: 0; text-align: center; font-size: 72px; font-weight: bold; color: #eee; transform: rotate(-25deg); }
        .footer { margin-top: 26px; font-size: 8px; color: #777; }
    </style>
</head>
<body>
    @if ($cancelled)
        <div class="watermark">ANULADA</div>
    @endif

    <table class="head">
        <tr>
            <td>
                <div class="brand">SPLENDID MOTIVATION</div>
                <div class="muted">Aluguer de equipamentos audiovisuais</div>
            </td>
            <td style="text-align: right">
                <div class="title">FATURA</div>
                <div><strong>{{ $f['invoice_number'] }}</strong></div>
                <div class="muted">Data: {{ $date }} · Encomenda {{ $f['number'] }}</div>
                <span class="badge {{ $cancelled ? 'void' : 'paid' }}">{{ $cancelled ? 'Anulada' : 'Paga' }}</span>
            </td>
        </tr>
    </table>

    @if ($cancelled)
        <div class="void-note">Fatura anulada: a reserva foi cancelada e o valor pago é reembolsado pelo mesmo meio de pagamento.</div>
    @endif

    <table class="parties">
        <tr>
            <td>
                <div class="label">EMITENTE</div>
                <strong>Splendid Motivation</strong><br>
                <span class="muted">NIF 500 000 000<br>Rua Engenheiro Costa Matos, Zona Industrial dos Valdos<br>Relva, 9500 Ponta Delgada<br>splendidmotivation.projetoes@gmail.com · +351 296 000 000</span>
            </td>
            <td>
                <div class="label">CLIENTE</div>
                <strong>{{ $f['customer']['name'] }}</strong><br>
                <span class="muted">
                    @if ($f['customer']['nif'])NIF {{ $f['customer']['nif'] }}<br>@endif
                    @if ($f['customer']['address']){{ $f['customer']['address'] }}<br>@endif
                    {{ $f['customer']['email'] }}
                </span>
            </td>
        </tr>
    </table>

    <table class="items">
        <tr><th>DESCRIÇÃO</th><th>QTD.</th><th>DIAS</th><th>PREÇO/DIA</th><th>TOTAL</th></tr>
        @foreach ($f['items'] as $item)
            <tr>
                <td>{{ $item['name'] }}</td>
                <td>{{ $item['quantity'] }}</td>
                <td>{{ $item['days'] }}</td>
                <td>{{ $eur($item['daily_rate']) }}</td>
                <td>{{ $eur($item['subtotal']) }}</td>
            </tr>
        @endforeach
        @if ($t['delivery_fee'] > 0)
            <tr><td>Entrega e recolha</td><td>1</td><td>—</td><td>—</td><td>{{ $eur($t['delivery_fee']) }}</td></tr>
        @endif
    </table>

    <table class="totals">
        <tr><td class="muted">Subtotal</td><td style="text-align: right">{{ $eur($t['subtotal']) }}</td></tr>
        <tr><td class="muted">IVA ({{ rtrim(rtrim(number_format($t['tax_rate'], 2, ',', ''), '0'), ',') }}%)</td><td style="text-align: right">{{ $eur($t['vat']) }}</td></tr>
        <tr><td class="muted">Caução (reembolsável)</td><td style="text-align: right">{{ $eur($t['deposit']) }}</td></tr>
        <tr class="grand"><td>Total pago</td><td style="text-align: right">{{ $eur($t['total']) }}</td></tr>
    </table>

    <p class="footer">Pago com {{ str_replace('Cartão', 'cartão', $f['payment_method']) }} · Documento processado por computador.</p>
</body>
</html>
