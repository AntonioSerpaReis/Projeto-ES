import Button from '@/Components/ui/forms/Button';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Filtros dos relatórios do Admin: período (com datas no "Personalizado") e equipamento. Ficam no URL
 * (?period=…&from=…&to=…&equipment_id=…), por isso a página pode ser partilhada.
 */
const selectClasses =
    'rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';
const dateClasses = 'rounded border border-border bg-bg px-3 py-[11px] text-sm+ text-text focus:border-text focus:ring-0';

/** Parâmetros do URL, sem os vazios e sem datas fora do "Personalizado". */
export function filterQuery({ period, from, to, equipment_id: equipmentId }) {
    const query = { period };
    if (period === 'custom') {
        query.from = from;
        query.to = to;
    }
    if (equipmentId) query.equipment_id = equipmentId;

    return Object.fromEntries(Object.entries(query).filter(([, v]) => v !== '' && v !== null && v !== undefined));
}

export default function ReportFilters({ routeName, filters, periods, equipment, today }) {
    const [period, setPeriod] = useState(filters.period);
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const apply = (next) =>
        router.get(route(routeName), filterQuery({ period, from, to, equipment_id: filters.equipment_id, ...next }), {
            preserveScroll: true,
            preserveState: true,
        });

    const changePeriod = (value) => {
        setPeriod(value);
        if (value !== 'custom') apply({ period: value });
    };

    return (
        <div className="flex flex-wrap items-center gap-3">
            <select aria-label="Equipamento" value={filters.equipment_id ?? ''} onChange={(e) => apply({ equipment_id: e.target.value })} className={`${selectClasses} max-w-[260px]`}>
                <option value="">Todos os equipamentos</option>
                {equipment.map((e) => (
                    <option key={e.id} value={e.id}>
                        {e.name}
                    </option>
                ))}
            </select>
            <select aria-label="Período" value={period} onChange={(e) => changePeriod(e.target.value)} className={selectClasses}>
                {periods.map((p) => (
                    <option key={p.value} value={p.value}>
                        {p.label}
                    </option>
                ))}
            </select>
            {period === 'custom' && (
                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply({ period: 'custom' });
                    }}
                >
                    <label className="sr-only" htmlFor="relatorio-de">
                        De
                    </label>
                    <input id="relatorio-de" type="date" required max={to || today} value={from} onChange={(e) => setFrom(e.target.value)} className={dateClasses} />
                    <span className="text-text-muted" aria-hidden="true">
                        –
                    </span>
                    <label className="sr-only" htmlFor="relatorio-ate">
                        Até
                    </label>
                    <input id="relatorio-ate" type="date" required min={from} max={today} value={to} onChange={(e) => setTo(e.target.value)} className={dateClasses} />
                    <Button type="submit" variant="outline" className="py-[11px]">
                        Aplicar
                    </Button>
                </form>
            )}
        </div>
    );
}
