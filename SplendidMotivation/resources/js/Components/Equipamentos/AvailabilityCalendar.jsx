import { baseCalendarOptions, blockedDays, dayStatus, inclusiveEnd, isoDay, nextSelection, rangeIsFree } from '@/lib/equipamentos/calendar';
import { toIso } from '@/lib/dates';
import FullCalendar from '@fullcalendar/react';
import '@fullcalendar/react/skeleton.css';

/**
 * Calendário de disponibilidade (Figma 12:1008) com o FullCalendar: semana começa à segunda e a seleção
 * (início → fim) a branco. Cada dia mostra quantas unidades sobram: verde (todas livres), âmbar (parte
 * reservada, mas ainda chega para a quantidade escolhida) e vermelho riscado (não chega). Clicar num dia
 * escolhe o início e depois o fim; também se pode arrastar. As datas também se escolhem nos campos da
 * página (teclado).
 *
 * `freeByDay` = { 'AAAA-MM-DD': unidades livres } só dos dias com reservas ou manutenções.
 */
export default function AvailabilityCalendar({ freeByDay = {}, stock = 1, quantity = 1, start, end, onSelect, initialMonth }) {
    const today = toIso(new Date());
    const freeOn = (iso) => freeByDay[iso] ?? stock;
    // Dias que não chegam para a quantidade escolhida: não se podem escolher nem atravessar.
    const booked = blockedDays(freeByDay, quantity);
    const bookedSet = new Set(booked);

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
                    if (info.isOther || info.isDisabled) return `${base} invisible`;
                    if (isSelected(iso)) return `${base} cursor-pointer bg-primary font-semibold text-on-primary`;
                    if (iso < today) return `${base} text-text-muted opacity-50`;
                    if (bookedSet.has(iso)) return `${base} cursor-not-allowed bg-red-500/20 text-red-300 line-through`;
                    if (freeOn(iso) < stock) return `${base} cursor-pointer bg-amber-400/15 text-amber-200 hover:bg-amber-400/25`;

                    return `${base} cursor-pointer bg-emerald-500/15 text-emerald-300 hover:bg-emerald-500/25`;
                }}
                dayCellTopClass="flex h-full items-center justify-center"
                dayCellInnerClass="hidden"
                dayCellBottomClass="hidden"
                dayCellTopContent={(info) => {
                    const iso = isoDay(info.date);
                    const label = `${info.dayNumberText}, ${dayStatus(freeOn(iso), stock, quantity)}`;

                    return (
                        <span aria-label={label} title={iso >= today ? label : undefined}>
                            {info.dayNumberText}
                        </span>
                    );
                }}
                dayHeaderContent={(info) => info.text.slice(0, 1)}
            />

            <div className="flex flex-wrap gap-5 text-xs+ text-text-muted">
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] bg-emerald-400" /> Disponível
                </span>
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] bg-amber-300" /> Parcialmente reservado
                </span>
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] bg-red-400" /> Indisponível
                </span>
                <span className="flex items-center gap-2">
                    <span className="size-3 rounded-[3px] bg-primary" /> A tua seleção
                </span>
            </div>
        </div>
    );
}
