<?php

/*
|--------------------------------------------------------------------------
| Carrinho, checkout e pagamentos (pagamentosopenapi_1.yaml)
|--------------------------------------------------------------------------
|
| As chaves dos gateways vêm só do .env (nunca do código nem do Git).
| Stripe: cartão (test mode em local). Eupago: MB WAY e referência Multibanco.
*/

return [

    'checkout' => [
        // Bloqueio de stock da reserva `pending` enquanto o cliente paga.
        'hold_minutes' => (int) env('CHECKOUT_HOLD_MINUTES', 15),

        // Taxa de entrega ao local (com IVA por cima, como o subtotal).
        'delivery_fee' => (float) env('CHECKOUT_DELIVERY_FEE', 30),

        // IVA (%) sobre o subtotal e a taxa de entrega. A caução não leva IVA.
        'tax_rate' => (float) env('CHECKOUT_TAX_RATE', 23),
    ],

    // Prefixo do número das faturas (bills.invoice_number): "FT 2026/000123".
    'invoice_prefix' => env('INVOICE_PREFIX', 'FT'),

    'stripe' => [
        // pk_test_... (frontend, Stripe.js) e sk_test_... (servidor). Os nomes são os do Laravel Cashier.
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        // whsec_...: sem ele os webhooks do Stripe são sempre recusados.
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // Diferença máxima (segundos) entre a assinatura do webhook e o relógio do servidor.
        'webhook_tolerance' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
    ],

    'eupago' => [
        // Sandbox em local; https://clientes.eupago.pt em produção.
        'base_url' => env('EUPAGO_BASE_URL', 'https://sandbox.eupago.pt'),
        'api_key' => env('EUPAGO_API_KEY'),
        // Chave do canal para os Webhooks 2.0 (assinatura HMAC e, se ativa, encriptação AES-256-CBC).
        // Sem ela os webhooks do Eupago são sempre recusados.
        'webhook_secret' => env('EUPAGO_WEBHOOK_SECRET'),
        // Dias para pagar uma referência Multibanco; a reserva fica bloqueada até ao fim desse prazo.
        'multibanco_days' => (int) env('EUPAGO_MULTIBANCO_DAYS', 2),
        // O cliente tem cerca de 5 minutos para aceitar o MB WAY na app; depois pode tentar de novo.
        'mbway_minutes' => (int) env('EUPAGO_MBWAY_MINUTES', 5),
        'timeout' => (int) env('EUPAGO_TIMEOUT', 15),
    ],

];
