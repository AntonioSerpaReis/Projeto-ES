import ReportFilters from '@/Components/Relatorios/ReportFilters';
import BarChart from '@/Components/ui/BarChart';
import Button from '@/Components/ui/Button';
import PageHeader from '@/Components/ui/PageHeader';
import RankedBars from '@/Components/ui/RankedBars';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { dayMonth, monthLong, monthShort } from '@/lib/dates';
import { euro } from '@/lib/money';
import { comparison, plural } from '@/lib/relatorios';
import { Head } from '@inertiajs/react';

/**
 * Admin · Dashboard (ecrã 6, Figma 5:417): atividade do site no período — clientes novos, reservas por mês,
 * mês com mais reservas, equipamentos mais reservados, ocupação de hoje e reservas recentes.
 * Com um equipamento escolhido, as reservas e a ocupação são só dele. O dinheiro está nos Relatórios financeiros.
 */
const statuses = {
    pending: { label: 'Pendente', variant: 'outline' },
    confirmed: { label: 'Pago', variant: 'solid' },
    in_progress: { label: 'Em curso', variant: 'outline' },
    completed: { label: 'Concluída', variant: 'muted' },
    cancelled: { label: 'Cancelada', variant: 'muted' },
};

function Panel({ title, subtitle, children, className = '' }) {
    return (
        <section className={`flex flex-col gap-6 rounded-frame border border-border bg-surface p-6 sm:p-7 ${className}`}>
            <div className="flex flex-col gap-1">
                <h2 className="text-[20px] font-semibold text-text">{title}</h2>
                {subtitle && <p className="text-sm text-text-muted">{subtitle}</p>}
            </div>
            {children}
        </section>
    );
}

function Highlight({ label, value, hint }) {
    return (
        <div className="flex flex-col gap-2 rounded-frame border border-border bg-surface px-6 py-5">
            <span className="text-sm text-text-muted">{label}</span>
            <span className="text-[22px] font-bold leading-tight text-text">{value}</span>
            {hint && <span className="text-xs+ text-text-muted">{hint}</span>}
        </div>
    );
}

function dates(start, end) {
    if (!start || !end) return '—';
    if (start === end) return dayMonth(start);

    return start.slice(0, 7) === end.slice(0, 7) ? `${Number(start.slice(8, 10))}–${dayMonth(end)}` : `${dayMonth(start)} – ${dayMonth(end)}`;
}

export default function Dashboard({ report: r, filters, periods, equipment, today }) {
    const scope = r.equipment ? ` · ${r.equipment.name}` : '';

    return (
        <AdminLayout active="dashboard">
            <Head title="Dashboard" />

            <PageHeader
                title="Dashboard"
                subtitle={`Atividade do site · ${r.period.label}${scope}`}
                actions={<Button href={`${route('admin.inventario')}?novo=1`}>+ Novo equipamento</Button>}
            />

            <div className="mb-6">
                <ReportFilters routeName="admin.dashboard" filters={filters} periods={periods} equipment={equipment} today={today} />
            </div>

            <div className="mb-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Clientes novos" value={r.new_users.value.toLocaleString('pt-PT')} {...comparison(r.new_users)} />
                <StatCard label="Reservas" value={r.reservations.value.toLocaleString('pt-PT')} {...comparison(r.reservations)} />
                <StatCard
                    label="Equipamentos alugados hoje"
                    value={`${r.rented_units_today} / ${r.total_units}`}
                    hint={plural(r.active_reservations, 'reserva ativa', 'reservas ativas')}
                />
                <StatCard label="Taxa de ocupação" value={`${r.occupancy_rate.toLocaleString('pt-PT')}%`} hint="hoje" />
            </div>

            <div className="mb-8 grid gap-5 sm:grid-cols-2">
                <Highlight
                    label={r.equipment ? `Mês com mais reservas · ${r.equipment.name}` : 'Mês com mais reservas'}
                    value={r.best_month ? monthLong(r.best_month.month) : '—'}
                    hint={r.best_month ? plural(r.best_month.count, 'reserva', 'reservas') : 'sem reservas no período'}
                />
                <Highlight
                    label="Equipamento mais reservado"
                    value={r.top_equipment?.equipment_name ?? '—'}
                    hint={r.top_equipment ? plural(r.top_equipment.reservations_count, 'reserva', 'reservas') : 'sem reservas no período'}
                />
            </div>

            <div className="mb-8 grid gap-6 xl:grid-cols-2">
                <Panel title="Reservas por mês" subtitle={`Reservas pagas${scope} · ${r.period.label}`}>
                    <BarChart
                        data={r.monthly_reservations.map((m) => ({ label: monthShort(m.month), value: m.count }))}
                        caption={`Reservas por mês${scope}`}
                    />
                </Panel>
                <Panel title="Mais reservados" subtitle={`Número de reservas · ${r.period.label}`}>
                    {r.most_reserved.length > 0 ? (
                        <RankedBars
                            items={r.most_reserved.map((e) => ({ name: e.equipment_name, value: e.reservations_count }))}
                            format={(v) => v.toLocaleString('pt-PT')}
                        />
                    ) : (
                        <p className="text-sm text-text-muted">Sem reservas no período.</p>
                    )}
                </Panel>
            </div>

            <Panel title="Clientes novos por mês" subtitle={`Registos no site · ${r.period.label}`} className="mb-8">
                <BarChart
                    data={r.monthly_new_users.map((m) => ({ label: monthShort(m.month), value: m.count }))}
                    caption="Clientes novos por mês"
                    height={150}
                />
            </Panel>

            <section className="overflow-hidden rounded-frame border border-border bg-surface">
                <div className="flex flex-col gap-1 p-6 sm:p-7">
                    <h2 className="text-[20px] font-semibold text-text">Reservas recentes</h2>
                    <p className="text-sm text-text-muted">Últimas encomendas de aluguer{scope}</p>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[760px] text-sm+">
                        <thead>
                            <tr className="border-y border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                                <th scope="col" className="px-7 py-3.5">ENCOMENDA</th>
                                <th scope="col" className="px-4 py-3.5">CLIENTE</th>
                                <th scope="col" className="px-4 py-3.5">EQUIPAMENTO</th>
                                <th scope="col" className="px-4 py-3.5">DATAS</th>
                                <th scope="col" className="px-4 py-3.5">ESTADO</th>
                                <th scope="col" className="px-7 py-3.5 text-right">TOTAL</th>
                            </tr>
                        </thead>
                        <tbody>
                            {r.recent_reservations.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-7 py-8 text-center text-text-muted">
                                        Ainda não há reservas.
                                    </td>
                                </tr>
                            )}
                            {r.recent_reservations.map((res) => {
                                const s = statuses[res.status] ?? statuses.pending;

                                return (
                                    <tr key={res.id} className="border-b border-border last:border-b-0">
                                        <td className="px-7 py-4 font-semibold text-text">{res.reference}</td>
                                        <td className="px-4 py-4 text-text">{res.client_name}</td>
                                        <td className="px-4 py-4 text-text-muted">{res.equipment_summary}</td>
                                        <td className="whitespace-nowrap px-4 py-4 text-text-muted">{dates(res.start_date, res.end_date)}</td>
                                        <td className="px-4 py-4">
                                            <StatusBadge label={s.label} variant={s.variant} />
                                        </td>
                                        <td className="px-7 py-4 text-right font-semibold text-text">{euro(res.total_amount)}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </section>
        </AdminLayout>
    );
}
