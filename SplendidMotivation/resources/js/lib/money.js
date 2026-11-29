/**
 * Preços no formato do mockup (pt-PT, símbolo antes): "€120" e "€1.020,00".
 */
const whole = new Intl.NumberFormat('pt-PT', { maximumFractionDigits: 0, useGrouping: true });
const cents = new Intl.NumberFormat('pt-PT', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: true });

// O Intl pt-PT não agrupa números de 4 algarismos (1020 → "1020"); o mockup usa "1.020".
function group(formatted) {
    const [int, dec] = formatted.split(',');
    const grouped = int.replace(/\s|\./g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return dec === undefined ? grouped : `${grouped},${dec}`;
}

/** "€120" (sem casas decimais). */
export function euro(value) {
    const n = Number(value ?? 0);

    return `${n < 0 ? '−' : ''}€${group(whole.format(Math.abs(n)))}`;
}

/** "€1.020,00" (com cêntimos). */
export function euroCents(value) {
    const n = Number(value ?? 0);

    return `${n < 0 ? '−' : ''}€${group(cents.format(Math.abs(n)))}`;
}
