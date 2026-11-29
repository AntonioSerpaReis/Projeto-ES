import BarChart from '@/Components/ui/BarChart';
import Button from '@/Components/ui/Button';
import PageHeader from '@/Components/ui/PageHeader';
import RankedBars from '@/Components/ui/RankedBars';
import StatCard from '@/Components/ui/StatCard';
import AdminLayout from '@/Layouts/AdminLayout';
import { euroCents } from '@/lib/money';
import { Head } from '@inertiajs/react';

/**
 * Admin · Relatórios financeiros (ecrã 23, Figma 47:1643). Dados de exemplo até à Fase 9.
 * "Exportar CSV" gera o ficheiro no browser com os movimentos visíveis.
 */
const thousands = (v) => v.toFixed(1).replace('.', ',');
const signed = (v) => `${v >= 0 ? '+' : ''}${euroCents(v)}`;

function exportCsv(movements) {
    const header = 'Data;Encomenda;Tipo;Método;Valor';
    const lines = movements.map((m) => [m.date, m.number, m.type, m.method, String(m.value).replace('.', ',')].join(';'));
    const bom = String.fromCharCode(0xfeff); // para o Excel abrir o UTF-8 com acentos
    const blob = new Blob([bom, [header, ...lines].join('\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = Object.assign(document.createElement('a'), { href: url, download: 'movimentos.csv' });
    a.click();
    URL.revokeObjectURL(url);
}

export default function Relatorios({ stats, monthly, by_category: byCategory, movements }) {
    return (
        <AdminLayout active="relatorios">
            <Head title="Relatórios financeiros" />

            <PageHeader
                title="Relatórios financeiros"
                subtitle="Receitas, cauções, reembolsos e taxas de atraso."
                actions={
                    <>
                        <select
                            aria-label="Período"
                            className="rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0"
                        >
                            <option>Últimos 8 meses</option>
                            <option>Este ano</option>
                        </select>
                        <Button variant="outline" onClick={() => exportCsv(movements)}>
                            Exportar CSV
                        </Button>
                        <Button disabled title="O PDF fica disponível em breve">
                            Exportar PDF
                        </Button>
                    </>
                }
            />

            <div className="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="mb-10 grid gap-6 xl:grid-cols-[1fr_380px]">
                <section className="flex flex-col gap-6 rounded-frame border border-border bg-surface p-6 sm:p-7">
                    <div className="flex flex-col gap-1">
                        <h2 className="text-[20px] font-semibold text-text">Receita mensal</h2>
                        <p className="text-sm text-text-muted">Receita por mês (€ milhares)</p>
                    </div>
                    <BarChart data={monthly} format={thousands} caption="Receita mensal em milhares de euros, abril a novembro" />
                </section>
                <section className="flex flex-col gap-6 rounded-frame border border-border bg-surface p-6 sm:p-7">
                    <div className="flex flex-col gap-1">
                        <h2 className="text-[20px] font-semibold text-text">Receita por categoria</h2>
                        <p className="text-sm text-text-muted">Percentagem do total</p>
                    </div>
                    <RankedBars items={byCategory} format={(v) => `${v}%`} ranked={false} />
                </section>
            </div>

            <section aria-labelledby="movimentos-titulo" className="flex flex-col gap-4">
                <div className="flex items-center justify-between">
                    <h2 id="movimentos-titulo" className="text-[20px] font-semibold text-text">
                        Movimentos recentes
                    </h2>
                    <span className="text-sm text-text-muted">Ver todos →</span>
                </div>
                <div className="overflow-x-auto rounded-frame border border-border bg-surface">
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
                            {movements.map((m) => (
                                <tr key={`${m.number}-${m.type}`} className="border-b border-border last:border-b-0">
                                    <td className="px-6 py-4 font-semibold text-text">{m.date}</td>
                                    <td className="px-4 py-4 text-text-muted">{m.number}</td>
                                    <td className="px-4 py-4 text-text-muted">{m.type}</td>
                                    <td className="px-4 py-4 text-text-muted">{m.method}</td>
                                    <td className="px-6 py-4 text-right text-text-muted">{signed(m.value)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </AdminLayout>
    );
}
