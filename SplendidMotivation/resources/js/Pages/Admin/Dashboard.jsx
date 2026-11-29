import BarChart from '@/Components/ui/BarChart';
import Button from '@/Components/ui/Button';
import PageHeader from '@/Components/ui/PageHeader';
import RankedBars from '@/Components/ui/RankedBars';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { euro } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';

/**
 * Admin · Dashboard (ecrã 6, Figma 5:417). Dados de exemplo até à Fase 9 (domínio Relatórios).
 */
const statusVariant = { Pago: 'solid', Pendente: 'outline', 'Em curso': 'outline' };

function Panel({ title, subtitle, action = null, children, className = '' }) {
    return (
        <section className={`flex flex-col gap-6 rounded-frame border border-border bg-surface p-6 sm:p-7 ${className}`}>
            <div className="flex items-start justify-between gap-4">
                <div className="flex flex-col gap-1">
                    <h2 className="text-[20px] font-semibold text-text">{title}</h2>
                    {subtitle && <p className="text-sm text-text-muted">{subtitle}</p>}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

export default function Dashboard({ period, stats, top_sales: topSales, most_rented: mostRented, recent }) {
    return (
        <AdminLayout active="dashboard">
            <Head title="Dashboard" />

            <PageHeader
                title="Dashboard"
                subtitle={`Visão geral do negócio · ${period}`}
                actions={
                    <>
                        <select
                            aria-label="Período"
                            className="rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0"
                        >
                            <option>Últimos 30 dias</option>
                            <option>Últimos 7 dias</option>
                            <option>Este ano</option>
                        </select>
                        <Button href={`${route('admin.inventario')}?novo=1`}>+ Novo equipamento</Button>
                    </>
                }
            />

            <div className="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="mb-8 grid gap-6 xl:grid-cols-2">
                <Panel
                    title="Top vendas"
                    subtitle="Receita por equipamento · Novembro"
                    action={
                        <Link href={route('admin.relatorios')} className="text-sm text-text-muted hover:text-text">
                            Ver tudo →
                        </Link>
                    }
                >
                    <RankedBars items={topSales} format={euro} />
                </Panel>
                <Panel
                    title="Mais alugados"
                    subtitle="Número de alugueres · Novembro"
                    action={
                        <Link href={route('admin.inventario')} className="text-sm text-text-muted hover:text-text">
                            Ver tudo →
                        </Link>
                    }
                >
                    <BarChart data={mostRented} caption="Número de alugueres por equipamento em novembro" />
                </Panel>
            </div>

            <section className="overflow-hidden rounded-frame border border-border bg-surface">
                <div className="flex flex-col gap-4 p-6 sm:flex-row sm:items-start sm:justify-between sm:p-7">
                    <div className="flex flex-col gap-1">
                        <h2 className="text-[20px] font-semibold text-text">Reservas recentes</h2>
                        <p className="text-sm text-text-muted">Últimas encomendas de aluguer</p>
                    </div>
                    <Button variant="outline" href={route('ops.levantamentos')} className="self-start">
                        Ver todas as reservas
                    </Button>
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
                            {recent.map((r) => (
                                <tr key={r.number} className="border-b border-border last:border-b-0">
                                    <td className="px-7 py-4 font-semibold text-text">{r.number}</td>
                                    <td className="px-4 py-4 text-text">{r.customer}</td>
                                    <td className="px-4 py-4 text-text-muted">{r.equipment}</td>
                                    <td className="px-4 py-4 text-text-muted">{r.dates}</td>
                                    <td className="px-4 py-4">
                                        <StatusBadge label={r.status} variant={statusVariant[r.status]} />
                                    </td>
                                    <td className="px-7 py-4 text-right font-semibold text-text">{euro(r.total)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </AdminLayout>
    );
}
