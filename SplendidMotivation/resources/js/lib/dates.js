/**
 * Datas no formato do mockup: "12 dez 2026", "12 dez", "Dezembro 2026".
 * Recebe strings ISO (AAAA-MM-DD) e trata-as como datas locais (sem fuso).
 */
const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
const MONTHS_LONG = [
    'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
];

export function parseIso(iso) {
    const [y, m, d] = String(iso).slice(0, 10).split('-').map(Number);

    return new Date(y, m - 1, d);
}

export function toIso(date) {
    const pad = (n) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** "12 dez 2026" */
export function shortDate(iso) {
    const d = parseIso(iso);

    return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
}

/** "12 dez" */
export function dayMonth(iso) {
    const d = parseIso(iso);

    return `${d.getDate()} ${MONTHS[d.getMonth()]}`;
}

/** "Dezembro 2026" */
export function monthTitle(year, monthIndex) {
    return `${MONTHS_LONG[monthIndex]} ${year}`;
}

/** Nº de dias de aluguer entre início e fim (inclusive: 12→15 dez = 3 dias, como no mockup). */
export function rentalDays(startIso, endIso) {
    if (!startIso || !endIso) return 0;
    const diff = Math.round((parseIso(endIso) - parseIso(startIso)) / 86400000);

    return Math.max(diff, 0);
}
