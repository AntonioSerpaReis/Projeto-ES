import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@stripe/stripe-js', () => ({ loadStripe: vi.fn(() => new Promise(() => {})) }));
vi.mock('@stripe/react-stripe-js', () => ({
    Elements: ({ children }) => children,
    useStripe: () => null,
    useElements: () => null,
    CardNumberElement: () => null,
    CardExpiryElement: () => null,
    CardCvcElement: () => null,
}));
vi.mock('@/Layouts/AppLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ href, children }) => <a href={href}>{children}</a> }));

const api = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@/lib/api', async (importOriginal) => ({ ...(await importOriginal()), default: api }));

import { dateTimeLabel, hasDebt } from '@/lib/pagamentos/acerto';
import Acerto from '@/Pages/Cliente/Acerto';

const base = {
    reservation_id: 48,
    order_reference: '#0048',
    status: 'proposed',
    payment_method: 'credit_card',
    payment_method_label: 'Visa •••• 4242',
    deposit: 100,
    late_fee: 30,
    damage_fee: 120,
    amount_due: 150,
    from_deposit: 100,
    excess: 50,
    contest_deadline: '2026-12-09T14:30:00Z',
    can_contest: true,
    dispute_reason: null,
    decision_note: null,
    charged: 0,
    returned: 0,
    outstanding: 0,
    outstanding_paid: false,
    damages: [
        { equipment_name: 'Painel LED', quantity: 1, damage_type: 'Dano físico', notes: 'Canto partido.', severity: 'high', photos: ['https://exemplo.pt/p.jpg'] },
    ],
};

describe('Acerto', () => {
    beforeEach(() => {
        api.post.mockReset();
        globalThis.route = vi.fn((name) => `/${name}`);
    });

    it('mostra o detalhe, as fotografias e o prazo para contestar', () => {
        render(<Acerto settlement={base} />);

        expect(screen.getByRole('status')).toHaveTextContent('Podes contestar até 9 dez, 13:30');
        expect(screen.getByText('Canto partido.')).toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'Fotografia 1 da avaria em Painel LED' })).toHaveAttribute('src', 'https://exemplo.pt/p.jpg');
        expect(screen.getByText(/Acima da caução/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Pagar/ })).not.toBeInTheDocument();
    });

    it('contesta com um motivo e deixa de mostrar o formulário', async () => {
        api.post.mockResolvedValue({ data: { message: 'Contestação registada.', data: { ...base, status: 'disputed', can_contest: false, dispute_reason: 'Já estava partido.' } } });
        render(<Acerto settlement={base} />);

        const button = screen.getByRole('button', { name: 'Contestar acerto' });
        expect(button).toBeDisabled();
        await userEvent.type(screen.getByLabelText('Motivo'), 'Já estava partido.');
        await userEvent.click(button);

        expect(api.post).toHaveBeenCalledWith('/acertos/48/contestacao', { reason: 'Já estava partido.' });
        expect(await screen.findByText('Contestação registada.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Contestar acerto' })).not.toBeInTheDocument();
    });

    it('com valor em dívida, paga por Multibanco e mostra a referência', async () => {
        const settled = { ...base, status: 'settled', can_contest: false, charged: 100, outstanding: 50 };
        api.post.mockResolvedValue({
            data: { message: 'Referência gerada.', multibanco: { entity: '12345', reference: '123 456 789', amount: 50 }, data: settled },
        });
        render(<Acerto settlement={settled} stripe_key={null} />);

        await userEvent.click(screen.getByRole('radio', { name: /Multibanco/ }));
        await userEvent.click(screen.getByRole('button', { name: /Pagar €50,00/ }));

        expect(api.post).toHaveBeenCalledWith('/acertos/48/pagamento', { payment_method: 'reference' });
        expect(await screen.findByText('123 456 789')).toBeInTheDocument();
    });
});

describe('lib/pagamentos/acerto', () => {
    it('formata a data no fuso dos Açores e deteta a dívida', () => {
        expect(dateTimeLabel('2026-12-09T14:30:00Z')).toBe('9 dez, 13:30');
        expect(dateTimeLabel(null)).toBeNull();
        expect(hasDebt({ status: 'settled', outstanding: 50, outstanding_paid: false })).toBe(true);
        expect(hasDebt({ status: 'proposed', outstanding: 50, outstanding_paid: false })).toBe(false);
    });
});
