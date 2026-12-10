import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api, router } = vi.hoisted(() => ({
    api: { patch: vi.fn(), post: vi.fn() },
    router: { reload: vi.fn(), visit: vi.fn() },
}));

vi.mock('@/lib/api', () => ({ default: api }));
vi.mock('@/lib/realtime', () => ({ useUserChannel: () => {}, prependNotification: (list) => list }));
vi.mock('@/Layouts/StaffLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router,
    Link: ({ href, children, onClick, ...props }) => (
        <a href={href} onClick={onClick} {...props}>
            {children}
        </a>
    ),
}));

import Notificacoes from '@/Pages/Staff/Notificacoes';

const notifications = [
    {
        id: 1, type: 'reservation', title: 'Nova reserva', body: 'Reserva #0048 · 7 a 9 dez.', when: 'Agora', read: false,
        category: 'reservas', action: { label: 'Ver encomenda', href: '/ops/reservas/48' },
    },
    {
        id: 2, type: 'pickup', title: 'Nova recolha atribuída', body: 'Recolha #0047.', when: 'Há 1 h', read: false,
        category: 'entregas', action: { label: 'Ver encomenda', href: '/ops/entregas/12' },
    },
    {
        id: 3, type: 'deposit', title: 'Devolução registada', body: 'Reserva #0040 · Ana · sem atraso nem danos · por Pedro.', when: 'Ontem', read: true,
        category: 'devolucoes', action: { label: 'Ver encomenda', href: '/ops/reservas/40' },
    },
];

beforeEach(() => vi.clearAllMocks());

describe('Staff · Notificações', () => {
    it('"Ver encomenda" marca como lida e só depois abre a encomenda', async () => {
        api.patch.mockResolvedValue({ data: {} });
        render(<Notificacoes notifications={notifications} />);
        expect(screen.getByRole('tab', { name: 'Não lidas · 2' })).toBeInTheDocument();

        await userEvent.click(screen.getAllByRole('link', { name: 'Ver encomenda' })[0]);

        expect(api.patch).toHaveBeenCalledWith('/notificacoes/1/ler');
        await waitFor(() => expect(router.visit).toHaveBeenCalledWith('/ops/reservas/48'));
        expect(router.reload).not.toHaveBeenCalled(); // um reload cancelava a navegação
        expect(screen.getByRole('tab', { name: 'Não lidas · 1' })).toBeInTheDocument();
    });

    it('abre a encomenda mesmo se a API falhar', async () => {
        api.patch.mockRejectedValue(new Error('rede'));
        render(<Notificacoes notifications={notifications} />);

        await userEvent.click(screen.getAllByRole('link', { name: 'Ver encomenda' })[1]);

        await waitFor(() => expect(router.visit).toHaveBeenCalledWith('/ops/entregas/12'));
    });

    it('cada separador mostra as suas notificações', async () => {
        render(<Notificacoes notifications={notifications} />);

        await userEvent.click(screen.getByRole('tab', { name: 'Reservas' }));
        expect(screen.getByText('Nova reserva')).toBeInTheDocument();
        expect(screen.queryByText('Nova recolha atribuída')).not.toBeInTheDocument();

        await userEvent.click(screen.getByRole('tab', { name: 'Entregas e recolhas' }));
        expect(screen.getByText('Nova recolha atribuída')).toBeInTheDocument();

        await userEvent.click(screen.getByRole('tab', { name: 'Devoluções e cauções' }));
        expect(screen.getByText('Devolução registada')).toBeInTheDocument();
        expect(screen.queryByText('Nova reserva')).not.toBeInTheDocument();
    });

    it('carregar no texto da notificação marca-a como lida', async () => {
        api.patch.mockResolvedValue({ data: {} });
        render(<Notificacoes notifications={notifications} />);

        await userEvent.click(screen.getByRole('button', { name: /^Nova recolha atribuída\s*Recolha #0047/ }));

        expect(api.patch).toHaveBeenCalledWith('/notificacoes/2/ler');
        expect(screen.getByRole('tab', { name: 'Não lidas · 1' })).toBeInTheDocument();
        expect(router.visit).not.toHaveBeenCalled();
    });
});
