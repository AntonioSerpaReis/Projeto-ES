import { monthTitle, parseIso, toIso } from '@/lib/dates';
import { useState } from 'react';

/**
 * Calendário de disponibilidade (Figma 12:1008): semana começa à segunda, dias reservados
 * a cinzento e a seleção (início → fim) a branco. Clicar num dia escolhe o início e depois o fim.
 */
const WEEKDAYS = ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'];
const WEEKDAYS_LONG = ['segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado', 'domingo'];

export default function AvailabilityCalendar({ booked = [], start, end, onSelect, initialMonth }) {
    const first = parseIso(start || initialMonth || toIso(new Date()));
    const [cursor, setCursor] = useState({ y: first.getFullYear(), m: first.getMonth() });
    const bookedSet = new Set(booked);

    const daysInMonth = new Date(cursor.y, cursor.m + 1, 0).getDate();
    const offset = (new Date(cursor.y, cursor.m, 1).getDay() + 6) % 7;
    const cells = [...Array(offset).fill(null), ...Array.from({ length: daysInMonth }, (_, i) => i + 1)];
    while (cells.length % 7) cells.push(null);

    const move = (delta) =>
        setCursor(({ y, m }) => {
            const d = new Date(y, m + delta, 1);

            return { y: d.getFullYear(), m: d.getMonth() };
        });

    const pick = (iso) => {
        if (!start || (start && end) || iso < start) onSelect(iso, '');
        else onSelect(start, iso);
    };

    return (
        <div className="flex flex-col gap-[18px]">
            <div className="flex items-center justify-between">
                <button type="button" onClick={() => move(-1)} aria-label="Mês anterior" className="px-1 text-xl text-text-muted hover:text-text">
                    ‹
                </button>
                <p className="text-sm+ font-semibold text-text" aria-live="polite">
                    {monthTitle(cursor.y, cursor.m)}
                </p>
                <button type="button" onClick={() => move(1)} aria-label="Mês seguinte" className="px-1 text-xl text-text-muted hover:text-text">
                    ›
                </button>
            </div>

            <div role="grid" className="grid grid-cols-7 gap-x-1 gap-y-[18px]">
                {WEEKDAYS.map((d, i) => (
                    <span key={i} role="columnheader" aria-label={WEEKDAYS_LONG[i]} className="text-center text-xs+ font-semibold text-text-muted">
                        {d}
                    </span>
                ))}
                {cells.map((day, i) => {
                    if (day === null) return <span key={`v${i}`} />;
                    const iso = toIso(new Date(cursor.y, cursor.m, day));
                    const isBooked = bookedSet.has(iso);
                    const selected = iso === start || iso === end || (start && end && iso > start && iso < end);

                    return (
                        <button
                            key={iso}
                            type="button"
                            disabled={isBooked}
                            onClick={() => pick(iso)}
                            aria-pressed={selected}
                            aria-label={`${day}${isBooked ? ', reservado' : ''}`}
                            className={`flex h-10 items-center justify-center rounded text-sm font-medium transition ${
                                selected
                                    ? 'bg-primary font-semibold text-on-primary'
                                    : isBooked
                                      ? 'cursor-not-allowed bg-surface-2 text-text-muted'
                                      : 'text-text hover:bg-surface-2'
                            }`}
                        >
                            {day}
                        </button>
                    );
                })}
            </div>

            <div className="flex flex-wrap gap-5 text-xs+ text-text-muted">
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] border border-border" /> Disponível
                </span>
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] bg-surface-2" /> Reservado
                </span>
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] bg-primary" /> A tua seleção
                </span>
            </div>
        </div>
    );
}
