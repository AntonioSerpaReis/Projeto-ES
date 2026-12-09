/**
 * Cartões guardados (GET /api/v1/pagamentos/cartoes): rótulos como no servidor (OrderPresenter).
 */
const brands = {
    visa: 'Visa',
    mastercard: 'Mastercard',
    amex: 'American Express',
    discover: 'Discover',
    diners: 'Diners Club',
    jcb: 'JCB',
    unionpay: 'UnionPay',
    cartes_bancaires: 'Cartes Bancaires',
};

/** "visa" → "Visa"; marca desconhecida → "Cartão". */
export function brandLabel(brand) {
    return brands[brand] ?? 'Cartão';
}

/** "Visa •••• 4242" (só "Visa" se faltarem os dígitos). */
export function cardLabel(card) {
    const brand = brandLabel(card.brand);

    return card.last4 ? `${brand} •••• ${card.last4}` : brand;
}

/** "12/2028", ou null se o Stripe não indicar a validade. */
export function cardExpiry(card) {
    if (!card.exp_month || !card.exp_year) return null;

    return `${String(card.exp_month).padStart(2, '0')}/${card.exp_year}`;
}
