import NotificationsPanel from '@/Components/Notificacoes/NotificationsPanel';
import AccountLayout from '@/Layouts/AccountLayout';
import { Head } from '@inertiajs/react';

/**
 * Notificações do cliente (ecrã 10, Figma 12:704): o painel NotificationsPanel (11:678) em página.
 */
export default function Notificacoes({ notifications = [] }) {
    return (
        <AccountLayout active="notificacoes">
            <Head title="Notificações" />
            <NotificationsPanel notifications={notifications} />
        </AccountLayout>
    );
}
