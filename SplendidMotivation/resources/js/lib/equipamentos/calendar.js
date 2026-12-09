import dayGridPlugin from '@fullcalendar/react/daygrid';
import interactionPlugin from '@fullcalendar/react/interaction';
import listPlugin from '@fullcalendar/react/list';
import ptLocale from '@fullcalendar/react/locales/pt';
import { monthTitle } from '@/lib/dates';

/**
 * Base do FullCalendar 7 (sem tema): pt-PT, semana a começar à segunda e as classes do design system
 * (tokens do Figma) em vez de um tema, para ficar igual ao mockup (Figma 12:1008).
 */
export const calendarPlugins = [dayGridPlugin, interactionPlugin, listPlugin];

export const baseCalendarOptions = {
    plugins: calendarPlugins,
    locale: ptLocale,
    firstDay: 1,
    height: 'auto',
    fixedWeekCount: false,
    buttons: {
        prev: { text: '‹', display: 'text', hint: 'Mês anterior' },
        next: { text: '›', display: 'text', hint: 'Mês seguinte' },
    },
    // "Dezembro 2026", como no Figma (o pt do FullCalendar diz "dezembro de 2026").
    titleFormat: (info) => monthTitle(info.date.year, info.date.month),
    toolbarClass: 'mb-[18px] flex items-center justify-between gap-3',
    toolbarTitleClass: 'text-sm+ font-semibold text-text',
    buttonClass: 'px-2 text-xl leading-none text-text-muted hover:text-text disabled:opacity-40',
    dayHeaderAlign: 'center',
    dayHeaderClass: 'pb-[18px] text-xs+ font-semibold uppercase text-text-muted',
};

/** Data do FullCalendar (DateMarker, em UTC com a hora local) → "2026-12-12". */
export function isoDay(date) {
    return date.toISOString().slice(0, 10);
}

/** Fim exclusivo do FullCalendar ("2026-12-16") → último dia incluído ("2026-12-15"). */
export function inclusiveEnd(exclusiveIso) {
    const d = new Date(`${exclusiveIso}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() - 1);

    return d.toISOString().slice(0, 10);
}

/** Último dia incluído → fim exclusivo, como o FullCalendar espera nos eventos de dia inteiro. */
export function exclusiveEnd(inclusiveIso) {
    const d = new Date(`${inclusiveIso}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + 1);

    return d.toISOString().slice(0, 10);
}

/** Dias (ordenados) com menos unidades livres do que a quantidade pedida. */
export function blockedDays(freeByDay, quantity = 1) {
    return Object.keys(freeByDay)
        .filter((iso) => freeByDay[iso] < quantity)
        .sort();
}

/** Texto do estado de um dia para o leitor de ecrã e a dica: "9 de 10 unidades livres", "esgotado"... */
export function dayStatus(free, stock, quantity = 1) {
    if (free <= 0) return 'esgotado';
    const units = `${free} de ${stock} ${stock === 1 ? 'unidade livre' : 'unidades livres'}`;
    if (free < quantity) return `${units}, não chega para ${quantity}`;

    return free < stock ? units : 'disponível';
}

/** Nenhum dia reservado entre `from` e `to` (inclusive). */
export function rangeIsFree(booked, from, to) {
    return booked.every((d) => d < from || d > to);
}

/**
 * Clique num dia do calendário de disponibilidade: devolve o novo [início, fim], ou null se o dia não se
 * pode escolher (reservado ou passado). O 1.º clique escolhe o início, o 2.º o fim; um fim que
 * atravessaria um dia reservado recomeça a seleção nesse dia.
 */
export function nextSelection({ start, end, booked, today }, iso) {
    if (booked.includes(iso) || iso < today) return null;
    if (!start || end || iso < start) return [iso, ''];

    return rangeIsFree(booked, start, iso) ? [start, iso] : [iso, ''];
}
