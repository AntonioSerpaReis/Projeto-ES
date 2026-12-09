import api from '@/lib/api';
import { router } from '@inertiajs/react';

/**
 * Marcar notificações como lidas (auth_notificacoesopenapi_1.yaml). A lista muda logo no ecrã;
 * se a API falhar, volta ao estado anterior. No fim atualiza o contador do sino (`notifications_unread`).
 */
const refreshBadge = () => router.reload({ only: ['notifications_unread'] });

export async function markNotificationRead(id, items, setItems) {
    const target = items.find((n) => n.id === id);
    if (!target || target.read) return;

    setItems((list) => list.map((n) => (n.id === id ? { ...n, read: true } : n)));

    try {
        await api.patch(`/notificacoes/${id}/ler`);
        refreshBadge();
    } catch {
        setItems((list) => list.map((n) => (n.id === id ? { ...n, read: false } : n)));
    }
}

export async function markAllNotificationsRead(items, setItems) {
    const unreadIds = items.filter((n) => !n.read).map((n) => n.id);
    if (unreadIds.length === 0) return;

    setItems((list) => list.map((n) => ({ ...n, read: true })));

    try {
        await api.post('/notificacoes/ler-todas');
        refreshBadge();
    } catch {
        setItems((list) => list.map((n) => (unreadIds.includes(n.id) ? { ...n, read: false } : n)));
    }
}

/**
 * "Ver encomenda": marca a notificação como lida e só depois abre a encomenda (um reload do sino
 * a meio cancelava a navegação). A página seguinte já traz o contador certo do servidor.
 */
export async function openNotification(notification, setItems) {
    if (!notification.read) {
        setItems((list) => list.map((n) => (n.id === notification.id ? { ...n, read: true } : n)));
        try {
            await api.patch(`/notificacoes/${notification.id}/ler`);
        } catch {
            // Sem rede: abre na mesma; a notificação volta a aparecer por ler ao recarregar.
        }
    }

    router.visit(notification.action.href);
}
