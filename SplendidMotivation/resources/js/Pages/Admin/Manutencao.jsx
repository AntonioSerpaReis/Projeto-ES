import Button from '@/Components/ui/Button';
import { InfoIcon, SearchIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Admin · Manutenção (ecrã 22, Figma 47:1440). As avarias registadas na devolução (Staff) entram
 * aqui automaticamente pelo evento equipment.damaged (Fase 6/7). Dados de exemplo até lá.
 */
const selectClasses =
    'rounded border border-border bg-bg py-2.5 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';

export default function Manutencao({ stats, items }) {
    const [search, setSearch] = useState('');
    const [type, setType] = useState('');
    const [status, setStatus] = useState('');
    const [list, setList] = useState(items);

    const rows = useMemo(() => {
        const term = search.trim().toLowerCase();

        return list
            .filter((m) => !term || `${m.equipment} ${m.reason}`.toLowerCase().includes(term))
            .filter((m) => !type || m.type === type)
            .filter((m) => !status || m.status === status);
    }, [list, search, type, status]);

    const statusOptions = [...new Set(items.map((m) => m.status)), 'Concluída'];

    return (
        <AdminLayout active="manutencao">
            <Head title="Manutenção" />

            <PageHeader
                title="Manutenção de equipamentos"
                subtitle="Acompanha reparações e revisões. As avarias registadas na devolução aparecem aqui automaticamente."
                actions={
                    <Button disabled title="Disponível em breve">
                        + Agendar manutenção
                    </Button>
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
                    <select aria-label="Tipo" value={type} onChange={(e) => setType(e.target.value)} className={selectClasses}>
                        <option value="">Tipo</option>
                        <option>Corretiva</option>
                        <option>Preventiva</option>
                    </select>
                    <select aria-label="Estado" value={status} onChange={(e) => setStatus(e.target.value)} className={selectClasses}>
                        <option value="">Estado</option>
                        {statusOptions.map((s) => (
                            <option key={s}>{s}</option>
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
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={7} className="px-6 py-10 text-center text-text-muted">
                                    Sem manutenções com estes filtros.
                                </td>
                            </tr>
                        )}
                        {rows.map((m) => (
                            <tr key={m.id} className="border-b border-border last:border-b-0">
                                <td className="px-6 py-4">
                                    <div className="flex items-center gap-4">
                                        <span aria-hidden="true" className="size-10 shrink-0 rounded bg-gradient-to-r from-[#333] to-[#0a0a0a]" />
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
                                    <StatusBadge label={m.status} variant={m.status === 'Concluída' ? 'muted' : 'outline'} />
                                </td>
                                <td className="px-6 py-4">
                                    {m.status === 'Em curso' ? (
                                        <button
                                            type="button"
                                            onClick={() => setList((l) => l.map((x) => (x.id === m.id ? { ...x, status: 'Concluída' } : x)))}
                                            className="font-medium text-text hover:underline"
                                        >
                                            Concluir
                                        </button>
                                    ) : (
                                        <span className="font-medium text-text-muted">Ver</span>
                                    )}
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
        </AdminLayout>
    );
}
