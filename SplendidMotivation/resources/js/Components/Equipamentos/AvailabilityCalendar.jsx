import { baseCalendarOptions, inclusiveEnd, isoDay, nextSelection, rangeIsFree } from '@/lib/calendar';
import { toIso } from '@/lib/dates';
import FullCalendar from '@fullcalendar/react';
import '@fullcalendar/react/skeleton.css';

/**
 * Calendário de disponibilidade (Figma 12:1008) com o FullCalendar: semana começa à segunda, dias
 * reservados a cinzento (riscados) e a seleção (início → fim) a branco. Clicar num dia escolhe o início
 * e depois o fim; também se pode arrastar. As datas também se escolhem nos campos da página (teclado).
 */
export default function AvailabilityCalendar({ booked = [], start, end, onSelect, initialMonth }) {
    const bookedSet = new Set(booked);
    const today = toIso(new Date());

    const isSelected = (iso) => iso === start || iso === end || (start && end && iso > start && iso < end);

    const pick = (iso) => {
        const next = nextSelection({ start, end, booked, today }, iso);
        if (next) onSelect(...next);
    };

    return (
        <div className="flex flex-col gap-[18px]">
            <FullCalendar
                {...baseCalendarOptions}
                initialView="dayGridMonth"
                initialDate={start || initialMonth || today}
                headerToolbar={{ start: 'prev', center: 'title', end: 'next' }}
                showNonCurrentDates={false}
                validRange={{ start: today.slice(0, 7) + '-01' }}
                selectable
                selectMinDistance={8}
                selectAllow={(info) => info.startStr >= today && rangeIsFree(booked, info.startStr, inclusiveEnd(info.endStr))}
                select={(info) => onSelect(info.startStr, inclusiveEnd(info.endStr))}
                dateClick={(info) => pick(info.dateStr)}
                dayCellClass={(info) => {
                    const iso = isoDay(info.date);
                    const base = 'm-[2px] my-[9px] h-10 rounded text-sm font-medium transition';
                    if (info.isOther) return `${base} invisible`;
                    if (isSelected(iso)) return `${base} cursor-pointer bg-primary font-semibold text-on-primary`;
                    if (bookedSet.has(iso)) return `${base} cursor-not-allowed bg-surface-2 text-text-muted line-through`;
                    if (iso < today) return `${base} text-text-muted opacity-50`;

                    return `${base} cursor-pointer text-text hover:bg-surface-2`;
                }}
                dayCellTopClass="flex h-full items-center justify-center"
                dayCellInnerClass="hidden"
                dayCellBottomClass="hidden"
                dayCellTopContent={(info) => (
                    <span aria-label={`${info.dayNumberText}${bookedSet.has(isoDay(info.date)) ? ', reservado' : ''}`}>{info.dayNumberText}</span>
                )}
                dayHeaderContent={(info) => info.text.slice(0, 1)}
            />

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
