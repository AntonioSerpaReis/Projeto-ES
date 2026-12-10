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

/** Nº de dias de aluguer, incluindo o primeiro e o último (12→14 dez = 3 dias; um só dia = 1), como o servidor. */
export function rentalDays(startIso, endIso) {
    if (!startIso || !endIso) return 0;
    const diff = Math.round((parseIso(endIso) - parseIso(startIso)) / 86400000);

    return diff < 0 ? 0 : diff + 1;
}

/** "05 jun 2026" (dia com 2 algarismos, como nas listas do mockup). */
export function paddedDate(iso) {
    return shortDate(iso).replace(/^(\d) /, '0$1 ');
}

/** Período: "12 – 15 dez 2026", "28 nov – 02 dez 2026" ou "05 jun 2026" (um só dia). */
export function periodLabel(startIso, endIso) {
    if (!endIso || startIso === endIso) return paddedDate(startIso);
    const [sd, sm, sy] = paddedDate(startIso).split(' ');
    const [, em, ey] = paddedDate(endIso).split(' ');
    if (sy !== ey) return `${paddedDate(startIso)} – ${paddedDate(endIso)}`;

    return sm === em ? `${sd} – ${paddedDate(endIso)}` : `${sd} ${sm} – ${paddedDate(endIso)}`;
}

/** "2026-11" → "Nov" (eixo dos gráficos mensais, como no mockup "Abr Mai Jun…"). */
export function monthShort(ym) {
    const m = MONTHS[Number(ym.slice(5, 7)) - 1];

    return m.charAt(0).toUpperCase() + m.slice(1);
}

/** "2026-11" → "Novembro 2026". */
export function monthLong(ym) {
    return monthTitle(ym.slice(0, 4), Number(ym.slice(5, 7)) - 1);
}
