import ScrollArea from '@/Components/ui/data/ScrollArea';
import ReportFilters, { filterQuery } from '@/Components/Relatorios/ReportFilters';
import BarChart from '@/Components/ui/data/BarChart';
import Button from '@/Components/ui/forms/Button';
import PageHeader from '@/Components/ui/layout/PageHeader';
import RankedBars from '@/Components/ui/data/RankedBars';
import StatCard from '@/Components/ui/data/StatCard';
import AdminLayout from '@/Layouts/AdminLayout';
import { dayMonth, monthLong, monthShort } from '@/lib/dates';
import { euro, euroCents } from '@/lib/money';
import { comparison, plural } from '@/lib/relatorios/relatorios';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Admin · Relatórios financeiros (ecrã 23, Figma 47:1643): quanto se faturou, a maior encomenda, o que se perdeu
 * em manutenções, cauções, taxas, danos e reembolsos, a faturação por mês e por categoria, os equipamentos que
 * mais faturaram e os movimentos. Exportar CSV/PDF descarrega o mesmo relatório pela API.
 */
const signed = (v) => `${v >= 0 ? '+' : '−'}${euroCents(Math.abs(v))}`;

function Panel({ title, subtitle, children }) {
    return (
        <section className="flex flex-col gap-6 rounded-frame border border-border bg-surface p-6 sm:p-7">
            <div className="flex flex-col gap-1">
                <h2 className="text-[20px] font-semibold text-text">{title}</h2>
                {subtitle && <p className="text-sm text-text-muted">{subtitle}</p>}
            </div>
            {children}
        </section>
    );
}

export default function Relatorios({ report: r, filters, periods, equipment, today }) {
    const [allMovements, setAllMovements] = useState(false);
    const k = r.kpis;
    const scope = r.equipment ? ` · ${r.equipment.name}` : '';
    const query = new URLSearchParams(filterQuery(filters)).toString();
    const max = Math.max(0, ...r.monthly_revenue.map((m) => m.amount));
    const inThousands = max >= 1000;
    const movements = allMovements ? r.recent_movements : r.recent_movements.slice(0, 5);

    return (
        <AdminLayout active="relatorios">
            <Head title="Relatórios financeiros" />

            <PageHeader
                title="Relatórios financeiros"
                subtitle={`Faturação, perdas, cauções e reembolsos · ${r.period.label}${scope}`}
                actions={
                    <>
                        <Button variant="outline" external href={`/api/v1/relatorios-financeiros/export/csv?${query}`}>
                            Exportar CSV
                        </Button>
                        <Button external href={`/api/v1/relatorios-financeiros/export/pdf?${query}`}>
                            Exportar PDF
                        </Button>
                    </>
                }
            />

            <div className="mb-6">
                <ReportFilters routeName="admin.relatorios" filters={filters} periods={periods} equipment={equipment} today={today} />
            </div>

            <div className="mb-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label={r.equipment ? `Faturado · ${r.equipment.name}` : 'Faturado'} value={euro(k.total_revenue.amount)} {...comparison(k.total_revenue)} />
                <StatCard label="Faturado este mês" value={euro(k.revenue_this_month.amount)} hint={monthLong(today.slice(0, 7))} />
                <StatCard
                    label="Maior encomenda"
                    value={k.largest_order ? euro(k.largest_order.amount) : '—'}
                    hint={k.largest_order ? `encomenda ${k.largest_order.order_reference}` : 'sem encomendas no período'}
                />
                <StatCard
                    label="Perdido em manutenções"
                    value={euro(k.maintenance_losses.amount)}
                    hint={`reparações ${euro(k.maintenance_losses.repair_costs)} · aluguer perdido ${euro(k.maintenance_losses.lost_rentals)}`}
                />
            </div>
            <div className="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Caução retida" value={euro(k.retained_deposits.amount)} hint={`em ${plural(k.retained_deposits.devolutions_count, 'devolução', 'devoluções')}`} />
                <StatCard label="Taxas de atraso" value={euro(k.late_fees.amount)} hint={plural(k.late_fees.late_returns_count, 'devolução com atraso', 'devoluções com atraso')} />
                <StatCard label="Danos cobrados" value={euro(k.damage_fees.amount)} hint={plural(k.damage_fees.damaged_items_count, 'item avariado', 'itens avariados')} />
                <StatCard label="Reembolsos" value={euro(k.refunds.amount)} hint={plural(k.refunds.cancellations_count, 'cancelamento', 'cancelamentos')} />
            </div>

            <div className="mb-8 grid gap-6 xl:grid-cols-[1fr_380px]">
                <Panel
                    title="Faturação mensal"
                    subtitle={`${inThousands ? 'Faturado por mês (€ milhares)' : 'Faturado por mês (€)'}${
                        r.best_month ? ` · melhor mês: ${monthLong(r.best_month.month)}, ${euro(r.best_month.amount)}` : ''
                    }`}
                >
                    <BarChart
                        data={r.monthly_revenue.map((m) => ({ label: monthShort(m.month), value: m.amount }))}
                        format={(v) => (inThousands ? (v / 1000).toLocaleString('pt-PT', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) : Math.round(v).toLocaleString('pt-PT'))}
                        caption={`Faturação mensal${scope}`}
                    />
                </Panel>
                <Panel title="Faturação por categoria" subtitle="Percentagem do aluguer">
                    {r.category_revenue_share.length > 0 ? (
                        <RankedBars
                            items={r.category_revenue_share.map((c) => ({ name: c.category_name, value: c.percentage }))}
                            format={(v) => `${v.toLocaleString('pt-PT')}%`}
                            ranked={false}
                        />
                    ) : (
                        <p className="text-sm text-text-muted">Sem alugueres no período.</p>
                    )}
                </Panel>
            </div>

            <div className="mb-10">
                <Panel title="Equipamentos que mais faturaram" subtitle={`Aluguer com IVA · ${r.period.label}`}>
                    {r.top_equipment_revenue.length > 0 ? (
                        <RankedBars items={r.top_equipment_revenue.map((e) => ({ name: e.equipment_name, value: e.revenue }))} format={euro} />
                    ) : (
                        <p className="text-sm text-text-muted">Sem alugueres no período.</p>
                    )}
                </Panel>
            </div>

            <section aria-labelledby="movimentos-titulo" className="flex flex-col gap-4">
                <div className="flex items-center justify-between">
                    <h2 id="movimentos-titulo" className="text-[20px] font-semibold text-text">
                        Movimentos recentes
                    </h2>
                    {r.recent_movements.length > 5 && (
                        <button type="button" onClick={() => setAllMovements((v) => !v)} className="text-sm text-text-muted hover:text-text">
                            {allMovements ? 'Ver menos ↑' : 'Ver todos →'}
                        </button>
                    )}
                </div>
                <ScrollArea label="Movimentos" className="rounded-frame border border-border bg-surface">
                    <table className="w-full min-w-[680px] text-sm+">
                        <thead>
                            <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                                <th scope="col" className="px-6 py-3.5">DATA</th>
                                <th scope="col" className="px-4 py-3.5">ENCOMENDA</th>
                                <th scope="col" className="px-4 py-3.5">TIPO</th>
                                <th scope="col" className="px-4 py-3.5">MÉTODO</th>
                                <th scope="col" className="px-6 py-3.5 text-right">VALOR</th>
                            </tr>
                        </thead>
                        <tbody>
                            {movements.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="px-6 py-8 text-center text-text-muted">
                                        Sem movimentos no período.
                                    </td>
                                </tr>
                            )}
                            {movements.map((m) => (
                                <tr key={m.payment_id} className="border-b border-border last:border-b-0">
                                    <td className="px-6 py-4 font-semibold text-text">{dayMonth(new Date(m.date).toLocaleDateString('sv-SE'))}</td>
                                    <td className="px-4 py-4 text-text-muted">{m.order_reference}</td>
                                    <td className="px-4 py-4 text-text-muted">{m.type_label}</td>
                                    <td className="px-4 py-4 text-text-muted">{m.method_label}</td>
                                    <td className="px-6 py-4 text-right text-text-muted">{signed(m.amount)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </ScrollArea>
            </section>
        </AdminLayout>
    );
}
