import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api, router, channel } = vi.hoisted(() => ({
    api: { patch: vi.fn(), post: vi.fn() },
    router: { reload: vi.fn() },
    channel: { handlers: {} },
}));

vi.mock('@/lib/api', () => ({ default: api }));
vi.mock('@inertiajs/react', () => ({ router, usePage: () => ({ props: { auth: { user: { id: 5 } } } }) }));
// WebSocket: guarda o handler para simular a chegada de um evento.
vi.mock('@/lib/realtime', async (importOriginal) => ({
    ...(await importOriginal()),
    useUserChannel: (event, handler) => {
        channel.handlers[event] = handler;
    },
}));

import NotificationsPanel from './NotificationsPanel';

const notifications = [
    { id: 1, type: 'reservation', title: 'Reserva #0418 confirmada', body: 'Pagamento recebido.', when: 'Há 2 h', read: false },
    { id: 2, type: 'deposit', title: 'Caução não cativada', body: 'Contacta-nos.', when: 'Ontem', read: false },
    { id: 3, type: 'catalog', title: 'Novidade', body: 'Novos equipamentos.', when: '02 nov', read: true },
];

beforeEach(() => {
    vi.clearAllMocks();
});

describe('NotificationsPanel', () => {
    it('marca uma notificação como lida na API e atualiza o contador do sino', async () => {
        api.patch.mockResolvedValue({ data: {} });
        render(<NotificationsPanel notifications={notifications} />);
        expect(screen.getByText('2 novas')).toBeInTheDocument();

        await userEvent.click(screen.getByRole('button', { name: /Reserva #0418 confirmada/ }));

        expect(api.patch).toHaveBeenCalledWith('/notificacoes/1/ler');
        expect(screen.getByText('1 nova')).toBeInTheDocument();
        await waitFor(() => expect(router.reload).toHaveBeenCalledWith({ only: ['notifications_unread'] }));
    });

    it('não chama a API para uma notificação já lida', async () => {
        render(<NotificationsPanel notifications={notifications} />);

        await userEvent.click(screen.getByRole('button', { name: /Novidade/ }));

        expect(api.patch).not.toHaveBeenCalled();
    });

    it('marca todas como lidas na API', async () => {
        api.post.mockResolvedValue({ data: { updated_count: 2 } });
        render(<NotificationsPanel notifications={notifications} />);

        await userEvent.click(screen.getByRole('button', { name: 'Marcar todas como lidas' }));

        expect(api.post).toHaveBeenCalledWith('/notificacoes/ler-todas');
        expect(screen.queryByText(/novas?$/)).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Marcar todas como lidas' })).toBeDisabled();
    });

    it('junta a notificação que chega pelo WebSocket, sem a repetir', () => {
        render(<NotificationsPanel notifications={notifications} />);
        const fresh = { id: 9, type: 'reminder', title: 'A tua reserva começa amanhã', body: 'Levantamento no armazém.', when: 'Agora', read: false };

        act(() => channel.handlers['notification.created']({ notification: fresh, unread_count: 3 }));
        act(() => channel.handlers['notification.created']({ notification: fresh, unread_count: 3 }));

        expect(screen.getAllByText('A tua reserva começa amanhã')).toHaveLength(1);
        expect(screen.getByText('3 novas')).toBeInTheDocument();
        expect(screen.getAllByRole('listitem')[0]).toHaveTextContent('A tua reserva começa amanhã');
    });

    it('volta ao estado anterior se a API falhar', async () => {
        api.patch.mockRejectedValue(new Error('rede'));
        render(<NotificationsPanel notifications={notifications} />);

        await userEvent.click(screen.getByRole('button', { name: /Reserva #0418 confirmada/ }));

        await waitFor(() => expect(screen.getByText('2 novas')).toBeInTheDocument());
        expect(router.reload).not.toHaveBeenCalled();
    });
});
