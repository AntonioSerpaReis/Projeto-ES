import { act, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { router, channel } = vi.hoisted(() => ({ router: { reload: vi.fn() }, channel: { handlers: {} } }));

vi.mock('@/lib/realtime', () => ({
    useUserChannel: (event, handler) => {
        channel.handlers[event] = handler;
    },
}));

vi.mock('@/Layouts/AppLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import PedidoConfirmado, { POLL_MS } from '@/Pages/Cliente/PedidoConfirmado';

const base = {
    id: 7,
    number: '#0007',
    start_date: '2026-12-20',
    end_date: '2026-12-22',
    payment_method: 'MB WAY',
    deposit: 50,
    deposit_label: 'Caução paga (devolvida no fim)',
    total_paid: 419,
};

describe('PedidoConfirmado', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        router.reload.mockReset();
        globalThis.route = vi.fn((name) => `/${name}`);
    });
    afterEach(() => vi.useRealTimers());

    it('confirmed: shows the server message and the deposit label, without claiming an email was sent', () => {
        render(<PedidoConfirmado order={{ ...base, status: 'confirmed', status_message: 'Reserva confirmada. Os detalhes e a fatura ficam no histórico de reservas.', awaiting_payment: false }} />);

        expect(screen.getByRole('heading', { name: 'Reserva confirmada' })).toBeInTheDocument();
        expect(screen.getByText('Caução paga (devolvida no fim)')).toBeInTheDocument();
        expect(screen.queryByText(/Enviámos/)).not.toBeInTheDocument();
        act(() => vi.advanceTimersByTime(POLL_MS * 2));
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('reloads as soon as the WebSocket says this reservation changed', () => {
        render(<PedidoConfirmado order={{ ...base, status: 'pending', status_message: 'A confirmar.', awaiting_payment: true }} />);

        act(() => channel.handlers['reservation.updated']({ reservation_id: 99, status: 'confirmed' }));
        expect(router.reload).not.toHaveBeenCalled();

        act(() => channel.handlers['reservation.updated']({ reservation_id: 7, status: 'confirmed' }));
        expect(router.reload).toHaveBeenCalledWith({ only: ['order'] });
    });

    it('awaiting payment: shows a pending icon and reloads the order until it is paid', () => {
        const { unmount } = render(
            <PedidoConfirmado order={{ ...base, status: 'pending', status_message: 'Aceite o pagamento na app MB WAY para confirmar a reserva.', awaiting_payment: true }} />,
        );

        expect(screen.getByRole('status', { name: 'A aguardar pagamento' })).toBeInTheDocument();
        act(() => vi.advanceTimersByTime(POLL_MS));
        expect(router.reload).toHaveBeenCalledWith({ only: ['order'] });

        unmount();
        act(() => vi.advanceTimersByTime(POLL_MS * 3));
        expect(router.reload).toHaveBeenCalledTimes(1);
    });
});
