import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { loadStripe } = vi.hoisted(() => ({ loadStripe: vi.fn(() => new Promise(() => {})) }));

vi.mock('@stripe/stripe-js', () => ({ loadStripe }));
vi.mock('@stripe/react-stripe-js', () => ({
    Elements: ({ children }) => children,
    useStripe: () => null,
    useElements: () => null,
    CardNumberElement: () => <div data-testid="card-number" />,
    CardExpiryElement: () => null,
    CardCvcElement: () => null,
}));
vi.mock('@/Layouts/AppLayout', () => ({ default: ({ children }) => children }));
vi.mock('@/Components/Reservas/OrderSummary', () => ({ default: ({ children }) => <div>{children}</div> }));
vi.mock('@/Components/Reservas/CheckoutSteps', () => ({ default: () => null }));
vi.mock('@/lib/reservas/checkout', () => ({ loadCheckout: () => null, clearCheckout: vi.fn(), checkoutPayload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { visit: vi.fn() },
    Link: ({ href, children }) => <a href={href}>{children}</a>,
}));

const api = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@/lib/api', async (importOriginal) => ({ ...(await importOriginal()), default: api }));

import Pagamento from '@/Pages/Cliente/Pagamento';

const cart = { items: [], totals: { total: 838 } };

describe('Pagamento', () => {
    beforeEach(() => {
        loadStripe.mockClear();
        globalThis.route = vi.fn((name) => `/${name}`);
    });

    it('without STRIPE_KEY the card is disabled and MB WAY is selected', () => {
        render(<Pagamento cart={cart} delivery_method="pickup" reservation_id={5} stripe_key={null} />);

        const card = screen.getByRole('radio', { name: /Cartão de crédito/ });
        expect(card).toBeDisabled();
        expect(card).not.toBeChecked();
        expect(screen.getByRole('radio', { name: /MB WAY/ })).toBeChecked();
        expect(screen.getByText('Indisponível de momento')).toBeInTheDocument();
        expect(loadStripe).not.toHaveBeenCalled();
    });

    it('só paga depois de autorizar a cobrança até ao valor da caução', async () => {
        api.post.mockResolvedValue({ data: { multibanco: null } });
        render(<Pagamento cart={cart} delivery_method="pickup" reservation_id={5} stripe_key={null} phone="+351912345678" />);

        const pay = screen.getByRole('button', { name: /Pagar/ });
        expect(pay).toBeDisabled();

        await userEvent.click(screen.getByRole('checkbox', { name: /Autorizo a cobrança de danos comprovados/ }));
        expect(pay).toBeEnabled();
        await userEvent.click(pay);

        expect(api.post).toHaveBeenCalledWith('/checkout/pagamento', {
            reservations_id: 5,
            payment_method: 'mbway',
            deposit_terms_accepted: true,
            mbway_phone: '+351912345678',
        });
    });

    it('with STRIPE_KEY the card is the default method', () => {
        render(<Pagamento cart={cart} delivery_method="pickup" reservation_id={5} stripe_key="pk_test_123" />);

        expect(screen.getByRole('radio', { name: /Cartão de crédito/ })).toBeChecked();
        expect(screen.getByTestId('card-number')).toBeInTheDocument();
    });
});
