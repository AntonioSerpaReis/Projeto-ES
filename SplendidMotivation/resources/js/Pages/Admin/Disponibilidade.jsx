import { InfoIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import AdminLayout from '@/Layouts/AdminLayout';
import api, { errorMessage } from '@/lib/api';
import { baseCalendarOptions, exclusiveEnd, inclusiveEnd, isoDay } from '@/lib/equipamentos/calendar';
import FullCalendar from '@fullcalendar/react';
import '@fullcalendar/react/skeleton.css';
import { Head, router } from '@inertiajs/react';
import { useCallback, useMemo, useRef, useState } from 'react';

/**
 * Admin · Disponibilidade (calendário central de inventário, RF10; sem frame no Figma: segue o
 * Admin · Manutenção, 47:1440). Por equipamento: unidades livres em cada dia, reservas e manutenções.
 * Os filtros ficam no URL; a ocupação do mês vem de GET /api/v1/admin/equipamentos/{id}/calendario.
 */
const selectClasses =
    'rounded border border-border bg-bg py-2.5 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';

const reservationStatus = { pending: 'Pendente', confirmed: 'Confirmada', in_progress: 'Em curso', completed: 'Concluída' };
const maintenanceStatus = { scheduled: 'Agendada', in_progress: 'Em curso', completed: 'Concluída' };

/** Cor das unidades livres do dia: verde (todas), âmbar (parte ocupada), vermelho (nenhuma). */
function freeClass(d) {
    if (d.available === 0) return 'text-red-300';

    return d.available < d.stock ? 'text-amber-200' : 'text-emerald-300';
}

/** Classes de cada evento: reservas a branco (pendentes com borda), manutenções tracejadas, concluídos esbatidos. */
function eventClasses(e) {
    const base = 'mx-[2px] mb-[2px] truncate rounded-[6px] border px-1.5 py-0.5 text-2xs font-semibold cursor-pointer';
    if (e.type === 'maintenance') return `${base} border-dashed border-text-muted bg-bg text-text`;
    if (e.status === 'completed') return `${base} border-border bg-surface-2 text-text-muted`;
    if (e.status === 'pending') return `${base} border-text bg-bg text-text`;

    return `${base} border-primary bg-primary text-on-primary`;
}

function Legend() {
    const item = (cls, label) => (
        <span className="flex items-center gap-2">
            <span className={`h-3 w-5 rounded-[3px] border ${cls}`} /> {label}
        </span>
    );

    return (
        <div className="flex flex-wrap gap-5 text-xs+ text-text-muted">
            {item('border-primary bg-primary', 'Reserva confirmada / em curso')}
            {item('border-text bg-bg', 'Reserva pendente')}
            {item('border-border bg-surface-2', 'Reserva concluída')}
            {item('border-dashed border-text-muted bg-bg', 'Manutenção')}
            <span className="flex items-center gap-2">
                <span className="h-3 w-5 rounded-[3px] bg-amber-300" /> Parcialmente ocupado
            </span>
            <span className="flex items-center gap-2">
                <span className="h-3 w-5 rounded-[3px] bg-red-400" /> Sem unidades livres
            </span>
        </div>
    );
}

export default function Disponibilidade({ categories, equipment, filters }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);
    const [loading, setLoading] = useState(false);

    const choices = filters.categoria ? equipment.filter((e) => e.category_id === filters.categoria) : equipment;
    const selected = equipment.find((e) => e.id === filters.equipamento) ?? null;

    const applyFilters = (patch) => {
        const next = { ...filters, ...patch };
        router.get(route('admin.disponibilidade'), Object.fromEntries(Object.entries(next).filter(([, v]) => v)), {
            preserveScroll: true,
        });
    };

    // Ao mudar de mês/vista, pede a ocupação do período visível (uma vez por período: o FullCalendar
    // volta a chamar datesSet quando as opções mudam).
    const lastRange = useRef(null);
    const load = useCallback(
        async ({ startStr, endStr }) => {
            if (!selected) return;
            const from = startStr.slice(0, 10);
            const to = inclusiveEnd(endStr.slice(0, 10));
            const key = `${selected.id}:${from}:${to}`;
            if (lastRange.current === key) return;
            lastRange.current = key;

            setLoading(true);
            setError(null);
            try {
                const { data: body } = await api.get(`/admin/equipamentos/${selected.id}/calendario`, { params: { from, to } });
                setData(body);
            } catch (err) {
                lastRange.current = null;
                setData(null);
                setError(errorMessage(err, 'Não foi possível carregar a disponibilidade.'));
            } finally {
                setLoading(false);
            }
        },
        [selected],
    );

    const days = useMemo(() => Object.fromEntries((data?.days ?? []).map((d) => [d.date, d])), [data]);
    const events = useMemo(
        () =>
            (data?.events ?? []).map((e) => ({
                id: `${e.type}-${e.id}`,
                title: `${e.title} · ${e.quantity} un.`,
                start: e.start,
                end: exclusiveEnd(e.end),
                allDay: true,
                extendedProps: e,
            })),
        [data],
    );

    const openEvent = ({ event }) => {
        const e = event.extendedProps;
        router.visit(e.type === 'reservation' ? route('ops.reservas.show', e.id) : route('admin.manutencao'));
    };

    return (
        <AdminLayout active="disponibilidade">
            <Head title="Disponibilidade" />

            <PageHeader
                title="Disponibilidade"
                subtitle="Unidades livres de cada equipamento por dia, com as reservas e as manutenções."
            />

            <div className="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                <select
                    aria-label="Categoria"
                    value={filters.categoria ?? ''}
                    onChange={(e) => applyFilters({ categoria: e.target.value ? Number(e.target.value) : null, equipamento: null })}
                    className={selectClasses}
                >
                    <option value="">Todas as categorias</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </select>
                <select
                    aria-label="Equipamento"
                    value={selected?.id ?? ''}
                    onChange={(e) => applyFilters({ equipamento: Number(e.target.value) })}
                    className={`${selectClasses} sm:min-w-[280px]`}
                    disabled={choices.length === 0}
                >
                    {choices.length === 0 && <option value="">Sem equipamentos nesta categoria</option>}
                    {choices.map((e) => (
                        <option key={e.id} value={e.id}>
                            {e.name}
                            {e.is_active ? '' : ' (desativado)'}
                        </option>
                    ))}
                </select>
                {selected && (
                    <p className="text-sm text-text-muted">
                        Stock total: <span className="font-semibold text-text">{selected.stock_total} un.</span>
                        {loading && <span aria-live="polite"> · a carregar…</span>}
                    </p>
                )}
            </div>

            {error && (
                <p role="alert" className="mb-5 rounded-card border border-border bg-surface px-5 py-4 text-sm text-text">
                    {error}
                </p>
            )}

            {selected ? (
                <section aria-label={`Calendário de ${selected.name}`} className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-5 sm:p-7">
                    <FullCalendar
                        key={selected.id}
                        {...baseCalendarOptions}
                        // Em ecrãs estreitos a grelha do mês fica apertada: abre na lista.
                        initialView={typeof window !== 'undefined' && window.matchMedia?.('(max-width: 639px)').matches ? 'listMonth' : 'dayGridMonth'}
                        headerToolbar={{ start: 'prev,next', center: 'title', end: 'dayGridMonth,listMonth' }}
                        buttons={{
                            ...baseCalendarOptions.buttons,
                            dayGridMonth: { text: 'Mês' },
                            listMonth: { text: 'Lista' },
                        }}
                        datesSet={load}
                        events={events}
                        eventClick={openEvent}
                        dayMaxEvents={3}
                        eventDisplay="block"
                        dayCellClass={(info) => {
                            const d = days[isoDay(info.date)];
                            // Linhas da grelha com ring (o skeleton do FullCalendar anula as bordas).
                            const base = 'min-h-[104px] ring-1 ring-inset ring-border';
                            if (info.isOther) return `${base} opacity-50`;

                            if (!d || d.available >= d.stock) return base;

                            return d.available === 0 ? `${base} bg-red-500/15` : `${base} bg-amber-400/10`;
                        }}
                        dayCellTopClass="w-full px-2 pt-1.5"
                        dayCellTopInnerClass="flex w-full items-start gap-2"
                        dayCellTopContent={(info) => {
                            const d = days[isoDay(info.date)];

                            return (
                                <>
                                    <span className="text-sm font-semibold text-text">{info.dayNumberText}</span>
                                    {d && (
                                        <span className={`ml-auto text-2xs font-semibold ${freeClass(d)}`}>
                                            {d.available}/{d.stock} livres
                                        </span>
                                    )}
                                </>
                            );
                        }}
                        eventClass={({ event }) => eventClasses(event.extendedProps)}
                        eventContent={({ event }) => {
                            const e = event.extendedProps;
                            const status = e.type === 'reservation' ? reservationStatus[e.status] : maintenanceStatus[e.status];

                            return <span title={`${event.title} · ${status ?? e.status}`}>{event.title}</span>;
                        }}
                        buttonClass={(info) =>
                            `rounded border px-3 py-1.5 text-sm font-medium ${
                                info.isSelected ? 'border-text bg-surface-2 text-text' : 'border-border text-text-muted hover:text-text'
                            }`
                        }
                        listDayClass="mb-4"
                        listDayHeaderClass="!flex-row items-baseline gap-2 border-b border-border pb-1.5 mb-2"
                        listDayHeaderInnerClass="text-sm font-semibold text-text first-letter:uppercase"
                        listDayAltFormat={{ weekday: 'long' }}
                        toolbarClass="mb-5 flex flex-wrap items-center justify-between gap-3"
                        toolbarTitleClass="text-[20px] font-semibold text-text"
                    />
                    <Legend />
                </section>
            ) : (
                <p className="rounded-frame border border-dashed border-border px-6 py-10 text-center text-sm text-text-muted">
                    Ainda não há equipamentos para mostrar.
                </p>
            )}

            <p className="mt-6 flex items-center gap-3 rounded-card border border-border px-5 py-4 text-sm text-text-muted">
                <InfoIcon className="size-4 shrink-0" />
                O último dia de cada reserva conta como ocupado (margem para a devolução). Carrega numa reserva para a abrir.
            </p>
        </AdminLayout>
    );
}
