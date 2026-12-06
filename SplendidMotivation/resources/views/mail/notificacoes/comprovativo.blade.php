@php($money = fn ($v) => \App\Mail\Notificacoes\ComprovativoPagamentoMail::money((float) $v))
@php($date = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y'))
<x-mail::message>
# Pagamento confirmado

Olá {{ $name }},

Recebemos o pagamento da reserva **{{ $receipt['reference'] }}**. A tua reserva está confirmada.

<x-mail::panel>
**Fatura:** {{ $receipt['invoice_number'] }}<br>
**Data:** {{ $receipt['issued_at'] }}<br>
**Método de pagamento:** {{ $receipt['payment_method'] }}
</x-mail::panel>

<x-mail::table>
| Equipamento | Qtd. | Datas | Subtotal |
| :---------- | :--: | :---- | -------: |
@foreach ($receipt['items'] as $item)
| {{ $item['name'] }} | {{ $item['quantity'] }} | {{ $date($item['start_date']) }} a {{ $date($item['end_date']) }} | {{ $money($item['subtotal']) }} |
@endforeach
</x-mail::table>

<x-mail::table>
| | |
| :-- | --: |
| Aluguer | {{ $money($receipt['totals']['subtotal'] - $receipt['totals']['delivery_fee']) }} |
@if ($receipt['totals']['delivery_fee'] > 0)
| Entrega | {{ $money($receipt['totals']['delivery_fee']) }} |
@endif
| IVA ({{ rtrim(rtrim(number_format($receipt['totals']['tax_rate'], 2, ',', ''), '0'), ',') }}%) | {{ $money($receipt['totals']['vat']) }} |
@if ($receipt['totals']['deposit'] > 0)
| Caução (devolvida no fim do aluguer) | {{ $money($receipt['totals']['deposit']) }} |
@endif
| **Total pago** | **{{ $money($receipt['totals']['total']) }}** |
</x-mail::table>

<x-mail::button :url="$invoiceUrl">
Ver fatura
</x-mail::button>

Guarda este email como comprovativo. Também encontras a reserva e a fatura no histórico de reservas do site.

Obrigado,<br>
{{ config('app.name') }}

<x-slot:subcopy>
Se o botão não funcionar, abre {{ $invoiceUrl }} no browser.
</x-slot:subcopy>
</x-mail::message>
