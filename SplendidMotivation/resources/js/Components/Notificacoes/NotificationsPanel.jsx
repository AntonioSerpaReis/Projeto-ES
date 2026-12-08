import {
    AlertIcon,
    CheckCircleIcon,
    ClockIcon,
    CreditCardIcon,
    TagIcon,
    TruckIcon,
} from '@/Components/ui/Icons';
import { markAllNotificationsRead, markNotificationRead, openNotification } from '@/lib/notificacoes/notifications';
import { prependNotification, useUserChannel } from '@/lib/realtime';
import { useState } from 'react';

/**
 * Painel de notificações (Figma 11:678): separadores Todas / Não lidas, não lidas com fundo
 * mais claro e ponto branco, "Marcar todas como lidas".
 * Marcar como lida grava na API (/api/v1/notificacoes); se falhar, volta ao estado anterior.
 * As notificações novas chegam em tempo real pelo WebSocket (`notification.created`).
 */
const icons = {
    reservation: CheckCircleIcon,
    reminder: ClockIcon,
    payment: CreditCardIcon,
    deposit: CreditCardIcon,
    catalog: TagIcon,
    delivery: TruckIcon,
    pickup: TruckIcon,
    damage: AlertIcon,
};

export default function NotificationsPanel({ notifications = [] }) {
    const [items, setItems] = useState(notifications);
    const [tab, setTab] = useState('all');
    useUserChannel('notification.created', (payload) => setItems((list) => prependNotification(list, payload?.notification)));
    const unread = items.filter((n) => !n.read).length;
    const visible = tab === 'unread' ? items.filter((n) => !n.read) : items;

    const markRead = (id) => markNotificationRead(id, items, setItems);
    const markAll = () => markAllNotificationsRead(items, setItems);

    const tabClass = (active) =>
        `-mb-px border-b-2 pb-3 text-sm+ ${active ? 'border-text font-semibold text-text' : 'border-transparent text-text-muted hover:text-text'}`;

    return (
        <section aria-labelledby="notificacoes-titulo" className="overflow-hidden rounded-frame border border-border bg-bg">
            <div className="flex flex-col gap-4 border-b border-border px-5 pt-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2.5">
                        <h1 id="notificacoes-titulo" className="text-lg font-semibold text-text">
                            Notificações
                        </h1>
                        {unread > 0 && (
                            <span className="rounded-full bg-primary px-2 py-0.5 text-xs font-bold text-on-primary">
                                {unread} {unread === 1 ? 'nova' : 'novas'}
                            </span>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={markAll}
                        disabled={unread === 0}
                        className="text-xs+ text-text-muted hover:text-text disabled:opacity-50"
                    >
                        Marcar todas como lidas
                    </button>
                </div>
                <div role="tablist" className="flex gap-6">
                    <button
                        type="button"
                        role="tab"
                        aria-selected={tab === 'all'}
                        onClick={() => setTab('all')}
                        className={tabClass(tab === 'all')}
                    >
                        Todas
                    </button>
                    <button
                        type="button"
                        role="tab"
                        aria-selected={tab === 'unread'}
                        onClick={() => setTab('unread')}
                        className={tabClass(tab === 'unread')}
                    >
                        Não lidas · {unread}
                    </button>
                </div>
            </div>

            {visible.length === 0 ? (
                <p className="px-5 py-12 text-center text-sm+ text-text-muted">Não tens notificações por ler.</p>
            ) : (
                <div role="tabpanel">
                    <ul>
                        {visible.map((n) => {
                            const Icon = icons[n.type] ?? CheckCircleIcon;

                            return (
                                <li key={n.id} className="border-b border-border last:border-b-0">
                                    <button
                                        type="button"
                                        onClick={() => (n.action ? openNotification(n, setItems) : markRead(n.id))}
                                        className={`flex w-full gap-3.5 px-5 py-5 text-left transition hover:bg-surface-2 ${n.read ? '' : 'bg-surface'}`}
                                    >
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full border border-border">
                                            <Icon className={`size-[18px] ${n.read ? 'text-text-muted' : 'text-text'}`} />
                                        </span>
                                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                                            <span className={`text-sm+ font-semibold ${n.read ? 'text-text-muted' : 'text-text'}`}>
                                                {n.title}
                                            </span>
                                            <span className="text-sm leading-5 text-text-muted">{n.body}</span>
                                            <span className="text-xs+ text-text-muted">{n.when}</span>
                                            {n.action && <span className="text-sm font-semibold text-text underline-offset-4">{n.action.label} ›</span>}
                                        </span>
                                        {!n.read && (
                                            <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary">
                                                <span className="sr-only">Não lida</span>
                                            </span>
                                        )}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}
        </section>
    );
}
