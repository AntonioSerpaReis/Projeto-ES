import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import CancelReservationModal from './CancelReservationModal';

const reservation = {
    id: 418,
    number: '#0418',
    start_date: '2026-12-12',
    end_date: '2026-12-15',
    total: 2643.15,
    items: [
        { name: 'Coluna Line Array 2000W', quantity: 2, days: 3 },
        { name: 'Painel LED Wall 3×2 m', quantity: 1, days: 2 },
        { name: 'Mesa de Mistura Digital', quantity: 1, days: 3 },
    ],
};

describe('CancelReservationModal', () => {
    it('mostra o resumo como no mockup e confirma com o motivo', async () => {
        const onConfirm = vi.fn();
        render(<CancelReservationModal reservation={reservation} onClose={() => {}} onConfirm={onConfirm} />);

        expect(await screen.findByText('Cancelar reserva #0418?')).toBeInTheDocument();
        expect(screen.getByText('12 – 15 dez 2026')).toBeInTheDocument();
        expect(screen.getByText('4 unidades (3 tipos)')).toBeInTheDocument();

        await userEvent.click(screen.getByRole('button', { name: 'Confirmar cancelamento' }));
        expect(onConfirm).toHaveBeenCalledWith(418, { reason: 'Mudança de planos', comment: '' });
    });

    it('mostra o erro do servidor e bloqueia os botões durante o pedido', async () => {
        render(
            <CancelReservationModal
                reservation={reservation}
                onClose={() => {}}
                onConfirm={() => {}}
                processing
                error="Só é possível cancelar até 48 horas antes do início da reserva."
            />,
        );

        expect(await screen.findByRole('alert')).toHaveTextContent('Só é possível cancelar até 48 horas');
        expect(screen.getByRole('button', { name: 'Confirmar cancelamento' })).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Manter reserva' })).toBeDisabled();
    });
});
