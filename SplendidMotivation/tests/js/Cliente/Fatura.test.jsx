import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Layouts/AppLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import Fatura from '@/Pages/Cliente/Fatura';

const order = {
    id: 418,
    number: '#0418',
    invoice_number: 'FT 2026/000418',
    issued_at: '2026-12-06',
    status: 'paid',
    payment_method: 'Visa •••• 4242',
    customer: { name: 'Ana Ribeiro', nif: '123456789', address: 'Rua A, 9500 Ponta Delgada', email: 'ana@example.com' },
    items: [{ id: 1, name: 'Painel LED', quantity: 1, days: 2, daily_rate: 100, subtotal: 200 }],
    totals: { subtotal: 200, delivery_fee: 0, vat: 46, tax_rate: 23, deposit: 50, total: 296 },
};

describe('Fatura', () => {
    beforeEach(() => {
        globalThis.route = vi.fn((name) => `/${name}`);
    });

    it('descarrega o PDF pela API e mostra o cartão usado', () => {
        render(<Fatura order={order} />);

        expect(screen.getByRole('link', { name: 'Descarregar PDF' })).toHaveAttribute('href', '/api/v1/reservas/418/fatura/pdf');
        expect(screen.getByText(/Visa •••• 4242/)).toBeInTheDocument();
    });
});
