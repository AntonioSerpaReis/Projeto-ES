import CancelReservationModal from '@/Components/Reservas/CancelReservationModal';
import Button from '@/Components/ui/forms/Button';
import { SearchIcon } from '@/Components/ui/Icons';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import AccountLayout from '@/Layouts/AccountLayout';
import api, { errorMessage } from '@/lib/api';
import { paddedDate, periodLabel } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { useUserChannel } from '@/lib/realtime';
import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Histórico de reservas (ecrã 7, Figma 9:454) com o modal Cancelar reserva (ecrã 17, Figma 44:1342).
 * As reservas e os totais vêm do servidor (HistoricoController); os separadores e a pesquisa filtram
 * a lista já carregada. Cancelar chama POST /api/v1/reservas/{id}/cancelar e recarrega os dados.
 */
const tabs = [
    { key: 'all', label: 'Todas', count: (s) => s.total },
    { key: 'active', label: 'Ativas', count: (s) => s.active },
    { key: 'completed', label: 'Concluídas', count: (s) => s.completed },
    { key: 'cancelled', label: 'Canceladas', count: (s) => s.cancelled },
];

const matchesTab = {
    all: () => true,
    active: (r) => ['pending', 'confirmed', 'in_progress'].includes(r.status),
    completed: (r) => r.status === 'completed',
    cancelled: (r) => r.status === 'cancelled',
};

function Stat({ label, value }) {
    return (
        <div className="flex flex-col gap-2 rounded-card border border-border bg-surface px-5 py-5">
            <span className="text-xs+ text-text-muted">{label}</span>
            <span className="text-[28px] font-bold text-text">{value}</span>
        </div>
    );
}

export default function Historico({ reservations = [], stats }) {
    const [tab, setTab] = useState('all');
    const [search, setSearch] = useState('');
    const [cancelling, setCancelling] = useState(null);
    const [cancelProcessing, setCancelProcessing] = useState(false);
    const [cancelError, setCancelError] = useState(null);

    // Reserva confirmada, cancelada ou expirada noutro lado (WebSocket): volta a pedir a lista.
    useUserChannel('reservation.updated', () => router.reload({ only: ['reservations', 'stats'] }));

    // A lista vem sempre das props: depois de um cancelamento, o router.reload traz a nova do servidor.
    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();

        return reservations
            .filter(matchesTab[tab])
            .filter((r) => !term || `${r.number} ${r.items.map((i) => i.name).join(' ')}`.toLowerCase().includes(term));
    }, [reservations, tab, search]);

    const openCancel = (reservation) => {
        setCancelError(null);
        setCancelling(reservation);
    };

    const closeCancel = () => {
        if (cancelProcessing) return;
        setCancelError(null);
        setCancelling(null);
    };

    const confirmCancel = async (id, { reason, comment }) => {
        setCancelProcessing(true);
        setCancelError(null);

        try {
            await api.post(`/reservas/${id}/cancelar`, { reason, comment: comment.trim() || null });
            setCancelling(null);
            router.reload({ only: ['reservations', 'stats'] });
        } catch (error) {
            setCancelError(errorMessage(error, 'Não foi possível cancelar a reserva. Tenta novamente.'));
        } finally {
            setCancelProcessing(false);
        }
    };

    return (
        <AccountLayout active="reservas">
            <Head title="Histórico de reservas" />

            <div className="flex flex-col gap-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="flex flex-col gap-1.5">
                        <h1 className="text-[30px] font-bold tracking-[-0.4px] text-text md:text-[36px]">Histórico de reservas</h1>
                        <p className="text-[15px] text-text-muted">Consulta e acompanha todas as reservas de equipamento que já fizeste.</p>
                    </div>
                    <Button variant="outline" disabled title="Disponível em breve" className="self-start">
                        Exportar histórico
                    </Button>
                </header>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Stat label="Reservas totais" value={stats.total} />
                    <Stat label="Ativas ou agendadas" value={stats.active} />
                    <Stat label="Total investido" value={euroCents(stats.invested)} />
                </div>

                <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div role="tablist" aria-label="Filtrar por estado" className="flex flex-wrap gap-1 self-start rounded border border-border bg-surface p-1">
                        {tabs.map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                role="tab"
                                aria-selected={tab === t.key}
                                onClick={() => setTab(t.key)}
                                className={`rounded-[6px] px-3 py-2 text-xs+ font-medium ${
                                    tab === t.key ? 'bg-primary font-semibold text-on-primary' : 'text-text-muted hover:text-text'
                                }`}
                            >
                                {t.label} · {t.count(stats)}
                            </button>
                        ))}
                    </div>
                    <div className="flex gap-2">
                        <label className="flex flex-1 items-center gap-2 rounded border border-border bg-surface-2 px-3 md:w-[260px]">
                            <SearchIcon className="size-3.5 text-text-muted" />
                            <span className="sr-only">Pesquisar reservas</span>
                            <input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Pesquisar nº ou equipamento"
                                className="w-full border-0 bg-transparent px-0 py-2.5 text-xs+ text-text placeholder:text-text-muted focus:ring-0"
                            />
                        </label>
                        <select
                            aria-label="Período"
                            className="rounded border border-border bg-bg py-2.5 pl-3 pr-8 text-xs+ font-medium text-text focus:border-text focus:ring-0"
                        >
                            <option>Todo o período</option>
                            <option>Últimos 30 dias</option>
                            <option>Este ano</option>
                        </select>
                    </div>
                </div>

                {visible.length === 0 ? (
                    <p className="rounded-frame border border-border bg-surface px-6 py-12 text-center text-sm+ text-text-muted">
                        Não há reservas com estes filtros.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-4">
                        {visible.map((r) => (
                            <li key={r.id} className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-5 sm:p-7">
                                <div className="flex items-center justify-between gap-3 border-b border-border pb-4">
                                    <p className="flex flex-wrap items-baseline gap-x-3">
                                        <span className="text-lg font-semibold text-text">Encomenda {r.number}</span>
                                        <span className="text-xs+ text-text-muted">Feita a {paddedDate(r.placed_at)}</span>
                                    </p>
                                    <StatusBadge status={r.status} />
                                </div>

                                <div className="flex flex-col gap-5 md:flex-row">
                                    <ul className="flex flex-1 flex-col gap-3">
                                        {r.items.map((item) => (
                                            <li key={item.name} className="flex items-center gap-4">
                                                <span aria-hidden="true" className="size-12 shrink-0 rounded bg-gradient-to-r from-[#333] to-[#0a0a0a]" />
                                                <span className="flex flex-col gap-0.5">
                                                    <span className="text-sm+ font-semibold text-text">{item.name}</span>
                                                    <span className="text-xs+ text-text-muted">
                                                        {item.quantity} un. · {item.days} {item.days === 1 ? 'dia' : 'dias'}
                                                    </span>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    <dl className="grid grid-cols-3 gap-4 md:w-[520px] md:shrink-0">
                                        <div className="flex flex-col gap-1">
                                            <dt className="text-2xs font-semibold tracking-label text-text-muted">PERÍODO</dt>
                                            <dd className="text-sm+ font-semibold text-text">{periodLabel(r.start_date, r.end_date)}</dd>
                                        </div>
                                        <div className="flex flex-col gap-1">
                                            <dt className="text-2xs font-semibold tracking-label text-text-muted">CAUÇÃO</dt>
                                            <dd className="flex flex-col">
                                                <span className="text-sm+ font-semibold text-text">{euroCents(r.deposit)}</span>
                                                <span className="text-xs text-text-muted">{r.deposit_status}</span>
                                            </dd>
                                        </div>
                                        <div className="flex flex-col items-end gap-1">
                                            <dt className="text-2xs font-semibold tracking-label text-text-muted">TOTAL</dt>
                                            <dd className="text-[22px] font-bold text-text">{euroCents(r.total)}</dd>
                                        </div>
                                    </dl>
                                </div>

                                <div className="flex flex-wrap gap-3">
                                    <Button variant="outline" disabled title="Disponível em breve" className="px-4 py-2.5 text-sm">
                                        Ver detalhes
                                    </Button>
                                    {r.has_invoice && (
                                        <Button variant="outline" href={route('reservas.fatura', r.id)} className="px-4 py-2.5 text-sm">
                                            Descarregar fatura
                                        </Button>
                                    )}
                                    {r.status === 'confirmed' && (
                                        <Button variant="outline" onClick={() => openCancel(r)} className="px-4 py-2.5 text-sm">
                                            Cancelar reserva
                                        </Button>
                                    )}
                                    {r.status === 'in_progress' && (
                                        <Button href="#contactos" external className="px-4 py-2.5 text-sm">
                                            Contactar suporte
                                        </Button>
                                    )}
                                    {r.settlement && (
                                        <Button
                                            variant={r.settlement.debt ? 'primary' : 'outline'}
                                            href={route('reservas.acerto', r.id)}
                                            className="px-4 py-2.5 text-sm"
                                        >
                                            {r.settlement.debt ? 'Pagar valor em dívida' : 'Ver acerto da caução'}
                                        </Button>
                                    )}
                                    {r.status === 'completed' && (
                                        <Button href={route('catalogo')} className="px-4 py-2.5 text-sm">
                                            Repetir reserva
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {visible.length > 0 && (
                    <Button variant="outline" disabled title="Disponível em breve" className="self-center">
                        Mostrar mais reservas
                    </Button>
                )}
            </div>

            <CancelReservationModal
                reservation={cancelling}
                onClose={closeCancel}
                onConfirm={confirmCancel}
                processing={cancelProcessing}
                error={cancelError}
            />
        </AccountLayout>
    );
}
