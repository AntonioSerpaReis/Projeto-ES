import Button from '@/Components/ui/Button';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head, router } from '@inertiajs/react';

/**
 * Staff · Levantamentos e devoluções (ecrã 25, Figma 48:1541): movimentos do armazém no dia escolhido
 * (GET /movimentos). As devoluções incluem as recolhas já feitas pela carrinha, por conferir.
 */
const pickupStatus = {
    picked_up: { label: 'Levantado', variant: 'outline' },
    to_pick_up: { label: 'Por levantar', variant: 'outline' },
};
const returnStatus = {
    late: { label: 'Em atraso', variant: 'solid' },
    to_return: { label: 'A devolver', variant: 'outline' },
    collected: { label: 'Por conferir', variant: 'outline' },
};

const small = 'px-3.5 py-2 text-xs+';

function MovementsTable({ id, title, rows, statuses, action, empty }) {
    return (
        <section id={id} aria-labelledby={`${id}-titulo`} className="flex scroll-mt-6 flex-col gap-4">
            <div className="flex items-center justify-between">
                <h2 id={`${id}-titulo`} className="text-[20px] font-semibold text-text">
                    {title}
                </h2>
                <span className="text-sm text-text-muted">
                    {rows.length} {rows.length === 1 ? 'reserva' : 'reservas'}
                </span>
            </div>
            <div className="overflow-x-auto rounded-frame border border-border bg-surface">
                <table className="w-full min-w-[860px] text-sm+">
                    <thead>
                        <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                            <th scope="col" className="px-6 py-3.5">RESERVA</th>
                            <th scope="col" className="px-4 py-3.5">CLIENTE</th>
                            <th scope="col" className="px-4 py-3.5">EQUIPAMENTOS</th>
                            <th scope="col" className="px-4 py-3.5">HORA</th>
                            <th scope="col" className="px-4 py-3.5">ESTADO</th>
                            <th scope="col" className="px-6 py-3.5">AÇÃO</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-6 py-8 text-center text-text-muted">
                                    {empty}
                                </td>
                            </tr>
                        )}
                        {rows.map((r) => {
                            const s = statuses[r.status];

                            return (
                                <tr key={r.id} className="border-b border-border last:border-b-0">
                                    <td className="px-6 py-4 font-semibold text-text">{r.number}</td>
                                    <td className="px-4 py-4 text-text-muted">{r.customer}</td>
                                    <td className="px-4 py-4 text-text-muted">{r.equipment}</td>
                                    <td className="whitespace-nowrap px-4 py-4 text-text-muted">{r.time}</td>
                                    <td className="px-4 py-4">
                                        <StatusBadge label={s.label} variant={s.variant} />
                                    </td>
                                    <td className="px-6 py-4">{action(r)}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

export default function Levantamentos({ date, days, stats, pickups, returns }) {
    const isToday = days[0]?.value === date;

    return (
        <StaffLayout active="levantamentos">
            <Head title="Levantamentos e devoluções" />

            <PageHeader
                title="Levantamentos e devoluções"
                subtitle="Reservas com movimento hoje. Regista a entrega e a receção do equipamento."
                actions={
                    <select
                        aria-label="Dia"
                        value={date}
                        onChange={(e) => router.get(route('ops.levantamentos'), { date: e.target.value }, { preserveScroll: true })}
                        className="rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0"
                    >
                        {days.map((d) => (
                            <option key={d.value} value={d.value}>
                                {d.label}
                            </option>
                        ))}
                    </select>
                }
            />

            <div className="mb-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="flex flex-col gap-10">
                <MovementsTable
                    id="levantamentos"
                    title={isToday ? 'Levantamentos de hoje' : 'Levantamentos do dia'}
                    rows={pickups}
                    empty="Sem levantamentos marcados neste dia."
                    statuses={pickupStatus}
                    action={(r) =>
                        r.status === 'picked_up' ? (
                            <Button variant="outline" href={route('ops.levantamentos.show', r.id)} className={small}>
                                Ver detalhes
                            </Button>
                        ) : (
                            <Button href={route('ops.levantamentos.show', r.id)} className={small}>
                                Registar levantamento
                            </Button>
                        )
                    }
                />
                <MovementsTable
                    id="devolucoes"
                    title={isToday ? 'Devoluções de hoje' : 'Devoluções do dia'}
                    rows={returns}
                    empty="Sem devoluções neste dia."
                    statuses={returnStatus}
                    action={(r) => (
                        <Button href={route('ops.devolucoes.show', r.id)} className={small}>
                            {r.status === 'collected' ? 'Conferir devolução' : 'Registar devolução'}
                        </Button>
                    )}
                />
            </div>
        </StaffLayout>
    );
}
