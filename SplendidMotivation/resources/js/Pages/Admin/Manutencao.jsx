import { MaintenanceModal, ScheduleMaintenanceModal } from '@/Components/Equipamentos/MaintenanceModals';
import Button from '@/Components/ui/forms/Button';
import { InfoIcon, SearchIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatCard from '@/Components/ui/data/StatCard';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Admin · Manutenção (ecrã 22, Figma 47:1440): manutenções reais com filtros no servidor (GET /manutencoes).
 * As avarias registadas na devolução entram aqui pela manutenção corretiva que abrem. Agendar e concluir
 * gravam pela API; concluir devolve logo as unidades ao catálogo.
 */
const selectClasses =
    'rounded border border-border bg-bg py-2.5 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';

export default function Manutencao({ stats, filters, types, statuses, items, equipment }) {
    const [search, setSearch] = useState(filters.search);
    const [scheduling, setScheduling] = useState(false);
    const [selected, setSelected] = useState(null); // { maintenance, completing }
    const first = useRef(true);

    const applyFilters = (next) =>
        router.get(
            route('admin.manutencao'),
            Object.fromEntries(Object.entries({ ...filters, search, ...next }).filter(([, v]) => v)),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    // Pesquisa no servidor, 300 ms depois de parar de escrever.
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return undefined;
        }
        const id = setTimeout(() => applyFilters({ search }), 300);

        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <AdminLayout active="manutencao">
            <Head title="Manutenção" />

            <PageHeader
                title="Manutenção de equipamentos"
                subtitle="Acompanha reparações e revisões. As avarias registadas na devolução aparecem aqui automaticamente."
                actions={
                    <Button onClick={() => setScheduling(true)}>+ Agendar manutenção</Button>
                }
            />

            <div className="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <label className="flex items-center gap-2.5 rounded border border-border bg-surface-2 px-4 lg:w-[360px]">
                    <SearchIcon className="size-3.5 text-text-muted" />
                    <span className="sr-only">Pesquisar equipamento ou avaria</span>
                    <input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Pesquisar equipamento ou avaria"
                        className="w-full border-0 bg-transparent px-0 py-3 text-sm+ text-text placeholder:text-text-muted focus:ring-0"
                    />
                </label>
                <div className="flex gap-3">
                    <select aria-label="Tipo" value={filters.type} onChange={(e) => applyFilters({ type: e.target.value })} className={selectClasses}>
                        <option value="">Tipo</option>
                        {types.map((t) => (
                            <option key={t.value} value={t.value}>
                                {t.label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Estado"
                        value={filters.status}
                        onChange={(e) => applyFilters({ status: e.target.value })}
                        className={selectClasses}
                    >
                        <option value="">Estado</option>
                        {statuses.map((st) => (
                            <option key={st.value} value={st.value}>
                                {st.label}
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            <div className="overflow-x-auto rounded-frame border border-border bg-surface">
                <table className="w-full min-w-[900px] text-sm+">
                    <thead>
                        <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                            <th scope="col" className="px-6 py-3.5">EQUIPAMENTO</th>
                            <th scope="col" className="px-4 py-3.5">TIPO</th>
                            <th scope="col" className="px-4 py-3.5">MOTIVO</th>
                            <th scope="col" className="px-4 py-3.5">ENTRADA</th>
                            <th scope="col" className="px-4 py-3.5">PREVISÃO</th>
                            <th scope="col" className="px-4 py-3.5">ESTADO</th>
                            <th scope="col" className="px-6 py-3.5">AÇÕES</th>
                        </tr>
                    </thead>
                    <tbody>
                        {items.length === 0 && (
                            <tr>
                                <td colSpan={7} className="px-6 py-10 text-center text-text-muted">
                                    {filters.search || filters.type || filters.status ? 'Sem manutenções com estes filtros.' : 'Ainda não há manutenções registadas.'}
                                </td>
                            </tr>
                        )}
                        {items.map((m) => (
                            <tr key={m.id} className="border-b border-border last:border-b-0">
                                <td className="min-w-[260px] px-6 py-4">
                                    <div className="flex items-center gap-4">
                                        {m.image_url ? (
                                            <img src={m.image_url} alt="" className="size-10 shrink-0 rounded object-cover" />
                                        ) : (
                                            <span aria-hidden="true" className="size-10 shrink-0 rounded bg-gradient-to-r from-[#333] to-[#0a0a0a]" />
                                        )}
                                        <span className="flex flex-col">
                                            <span className="font-semibold text-text">{m.equipment}</span>
                                            <span className="text-xs+ text-text-muted">{m.unit}</span>
                                        </span>
                                    </div>
                                </td>
                                <td className="px-4 py-4 text-text-muted">{m.type}</td>
                                <td className="px-4 py-4 text-text-muted">{m.reason}</td>
                                <td className="px-4 py-4 text-text-muted">{m.start}</td>
                                <td className="px-4 py-4 text-text-muted">{m.due}</td>
                                <td className="px-4 py-4">
                                    <StatusBadge label={m.status_label} variant={m.status === 'completed' ? 'muted' : 'outline'} />
                                </td>
                                <td className="px-6 py-4">
                                    <button
                                        type="button"
                                        onClick={() => setSelected({ maintenance: m, completing: m.status === 'in_progress' })}
                                        className="font-medium text-text hover:underline"
                                    >
                                        {m.status === 'in_progress' ? 'Concluir' : 'Ver'}
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <p className="mt-6 flex items-center gap-3 rounded-card border border-border px-5 py-4 text-sm text-text-muted">
                <InfoIcon className="size-4 shrink-0" />
                Quando uma manutenção é concluída, o equipamento volta automaticamente a ficar disponível no catálogo e no
                calendário de reservas.
            </p>

            <ScheduleMaintenanceModal show={scheduling} equipment={equipment} onClose={() => setScheduling(false)} />
            <MaintenanceModal
                key={selected?.maintenance.id ?? 'nenhuma'}
                maintenance={selected?.maintenance ?? null}
                completing={selected?.completing ?? false}
                onClose={() => setSelected(null)}
            />
        </AdminLayout>
    );
}
