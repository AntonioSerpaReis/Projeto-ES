import { parseIso, toIso } from '@/lib/dates';

/**
 * Escolha do dia nos painéis do Staff (Levantamentos, Devoluções, Entregas e Recolhas): qualquer dia
 * no calendário, setas para o dia anterior/seguinte e "Hoje". Chama `onChange` com a data AAAA-MM-DD.
 * Sem frame próprio no Figma: usa os campos e botões do design system.
 */
const control =
    'rounded border border-border bg-bg text-sm+ font-medium text-text focus:border-text focus:ring-0 disabled:cursor-not-allowed disabled:opacity-40';

function shift(iso, days) {
    const d = parseIso(iso);
    d.setDate(d.getDate() + days);

    return toIso(d);
}

export default function DayPicker({ date, today, onChange }) {
    const go = (value) => value && value !== date && onChange(value);

    return (
        <div className="flex items-center gap-2" role="group" aria-label="Escolher o dia">
            <button type="button" onClick={() => go(shift(date, -1))} aria-label="Dia anterior" className={`${control} px-3 py-3 leading-none`}>
                <span aria-hidden="true">‹</span>
            </button>
            <input
                type="date"
                aria-label="Dia"
                value={date}
                onChange={(e) => go(e.target.value)}
                className={`${control} px-4 py-[11px] [color-scheme:dark]`}
            />
            <button type="button" onClick={() => go(shift(date, 1))} aria-label="Dia seguinte" className={`${control} px-3 py-3 leading-none`}>
                <span aria-hidden="true">›</span>
            </button>
            <button type="button" onClick={() => go(today)} disabled={date === today} className={`${control} px-4 py-3`}>
                Hoje
            </button>
        </div>
    );
}
