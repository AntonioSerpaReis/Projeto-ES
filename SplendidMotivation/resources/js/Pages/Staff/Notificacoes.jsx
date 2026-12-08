import Button from '@/Components/ui/forms/Button';
import { AlertIcon, CalendarIcon, CheckIcon, ClockIcon, CreditCardIcon, TruckIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StaffLayout from '@/Layouts/StaffLayout';
import { markAllNotificationsRead, markNotificationRead, openNotification } from '@/lib/notificacoes/notifications';
import { prependNotification, useUserChannel } from '@/lib/realtime';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Staff · Notificações (ecrã 31, Figma 59:1910). Dados reais; marcar como lida grava na API.
 * `pickup` = recolha (separador Recolhas). As novas chegam em tempo real pelo WebSocket (Reverb).
 * "Ver encomenda" abre a reserva (ou a paragem atribuída) e marca a notificação como lida.
 */
const icons = {
    delivery: TruckIcon,
    pickup: TruckIcon,
    schedule: CalendarIcon,
    reminder: ClockIcon,
    done: CheckIcon,
    damage: AlertIcon,
    payment: CreditCardIcon,
};

const rules = [
    { title: 'Entrega criada', text: 'Quando o cliente escolhe entrega e o pagamento é confirmado · in-app + email' },
    { title: 'Véspera da entrega', text: 'Lembrete às 18h com as entregas do dia seguinte e a rota otimizada · in-app + email' },
    { title: 'Alterações', text: 'Entrega reagendada ou cancelada pelo cliente ou pelo Admin · in-app' },
    { title: 'Preferências', text: 'Canais configuráveis em Conta › Notificações' },
];

export default function Notificacoes({ notifications = [] }) {
    const [items, setItems] = useState(notifications);
    const [tab, setTab] = useState('all');
    useUserChannel('notification.created', (payload) => setItems((list) => prependNotification(list, payload?.notification)));
    const unread = items.filter((n) => !n.read).length;
    const markRead = (n) => markNotificationRead(n.id, items, setItems);

    const tabs = [
        { key: 'all', label: 'Todas', filter: () => true },
        { key: 'unread', label: `Não lidas · ${unread}`, filter: (n) => !n.read },
        { key: 'entregas', label: 'Entregas', filter: (n) => n.category === 'entregas' },
        { key: 'recolhas', label: 'Recolhas', filter: (n) => n.category === 'recolhas' },
    ];
    const visible = items.filter(tabs.find((t) => t.key === tab).filter);

    return (
        <StaffLayout active="notificacoes">
            <Head title="Notificações" />

            <PageHeader
                title="Notificações"
                subtitle="Alertas de entregas e operações atribuídas a ti."
                actions={
                    <button
                        type="button"
                        onClick={() => markAllNotificationsRead(items, setItems)}
                        disabled={unread === 0}
                        className="text-sm text-text-muted hover:text-text disabled:opacity-50"
                    >
                        Marcar todas como lidas
                    </button>
                }
            />

            <div role="tablist" aria-label="Filtrar notificações" className="mb-6 inline-flex flex-wrap gap-1 rounded border border-border bg-surface p-1">
                {tabs.map((t) => (
                    <button
                        key={t.key}
                        type="button"
                        role="tab"
                        aria-selected={tab === t.key}
                        onClick={() => setTab(t.key)}
                        className={`rounded-[6px] px-4 py-2 text-sm font-medium ${
                            tab === t.key ? 'bg-primary font-semibold text-on-primary' : 'text-text-muted hover:text-text'
                        }`}
                    >
                        {t.label}
                    </button>
                ))}
            </div>

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <ul className="min-w-0 flex-1 overflow-hidden rounded-frame border border-border">
                    {visible.length === 0 && <li className="px-6 py-12 text-center text-sm+ text-text-muted">Sem notificações.</li>}
                    {visible.map((n) => {
                        const Icon = icons[n.type] ?? CheckIcon;

                        return (
                            <li
                                key={n.id}
                                className={`flex gap-4 border-b border-border px-6 py-5 last:border-b-0 ${n.read ? 'bg-bg' : 'bg-surface'}`}
                            >
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-full border border-border">
                                    <Icon className={`size-[18px] ${n.read ? 'text-text-muted' : 'text-text'}`} />
                                </span>
                                <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                    {/* Carregar no texto marca como lida. */}
                                    <button type="button" onClick={() => markRead(n)} className="flex flex-col gap-1.5 text-left">
                                        <span className={`text-[15px] font-semibold ${n.read ? 'text-text-muted' : 'text-text'}`}>{n.title}</span>
                                        <span className="text-sm leading-5 text-text-muted">{n.body}</span>
                                    </button>
                                    <div className="flex items-center gap-3">
                                        <span className="text-xs+ text-text-muted">{n.when}</span>
                                        {n.action && (
                                            // Abre a encomenda e marca a notificação como lida (Ctrl/clique do meio: novo separador).
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                href={n.action.href}
                                                onClick={(e) => {
                                                    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                                                    e.preventDefault();
                                                    openNotification(n, setItems);
                                                }}
                                            >
                                                {n.action.label}
                                            </Button>
                                        )}
                                    </div>
                                </div>
                                {!n.read && (
                                    <button
                                        type="button"
                                        onClick={() => markRead(n)}
                                        className="mt-1.5 size-2 shrink-0 rounded-full bg-primary"
                                        aria-label={`Marcar "${n.title}" como lida`}
                                    />
                                )}
                            </li>
                        );
                    })}
                </ul>

                <aside className="flex flex-col gap-4 rounded-frame border border-border bg-surface p-6 xl:w-[360px] xl:shrink-0">
                    <h2 className="text-lg font-semibold text-text">Quando és notificado</h2>
                    <dl className="flex flex-col gap-4">
                        {rules.map((r) => (
                            <div key={r.title} className="flex flex-col gap-1">
                                <dt className="text-sm+ font-semibold text-text">{r.title}</dt>
                                <dd className="text-xs+ leading-[18px] text-text-muted">{r.text}</dd>
                            </div>
                        ))}
                    </dl>
                </aside>
            </div>
        </StaffLayout>
    );
}
