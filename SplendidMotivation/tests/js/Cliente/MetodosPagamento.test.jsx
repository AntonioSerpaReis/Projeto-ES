import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Layouts/AccountLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => children }));

const api = vi.hoisted(() => ({ get: vi.fn(), delete: vi.fn() }));
vi.mock('@/lib/api', async (importOriginal) => ({ ...(await importOriginal()), default: api }));

import { brandLabel, cardExpiry, cardLabel } from '@/lib/pagamentos/cartoes';
import MetodosPagamento from '@/Pages/Cliente/MetodosPagamento';

const visa = { id: 'pm_visa', brand: 'visa', last4: '4242', exp_month: 12, exp_year: 2028, in_use: true };
const master = { id: 'pm_master', brand: 'mastercard', last4: '4444', exp_month: 3, exp_year: 2027, in_use: false };

describe('MetodosPagamento', () => {
    beforeEach(() => {
        api.get.mockReset();
        api.delete.mockReset();
    });

    it('lista os cartões e não deixa remover o que está em uso', async () => {
        api.get.mockResolvedValue({ data: { data: [visa, master] } });
        render(<MetodosPagamento />);

        expect(await screen.findByText('Visa •••• 4242')).toBeInTheDocument();
        expect(screen.getByText('Expira 12/2028')).toBeInTheDocument();
        expect(screen.getByText('Em uso')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Remover Visa •••• 4242' })).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Remover Mastercard •••• 4444' })).toBeEnabled();
        expect(api.get).toHaveBeenCalledWith('/pagamentos/cartoes');
    });

    it('remove um cartão depois de confirmar', async () => {
        api.get.mockResolvedValue({ data: { data: [visa, master] } });
        api.delete.mockResolvedValue({ status: 204 });
        render(<MetodosPagamento />);

        await userEvent.click(await screen.findByRole('button', { name: 'Remover Mastercard •••• 4444' }));
        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByText(/O Mastercard •••• 4444 deixa de ficar guardado/)).toBeInTheDocument();
        await userEvent.click(within(dialog).getByRole('button', { name: 'Remover cartão' }));

        expect(api.delete).toHaveBeenCalledWith('/pagamentos/cartoes/pm_master');
        expect(await screen.findByRole('status')).toHaveTextContent('Mastercard •••• 4444 removido.');
        expect(screen.queryByText('Mastercard •••• 4444')).not.toBeInTheDocument();
        expect(screen.getByText('Visa •••• 4242')).toBeInTheDocument();
    });

    it('mostra o erro da API quando não consegue remover', async () => {
        api.get.mockResolvedValue({ data: { data: [master] } });
        api.delete.mockRejectedValue({ response: { status: 409, data: { message: 'Este cartão garante a caução.' } } });
        render(<MetodosPagamento />);

        await userEvent.click(await screen.findByRole('button', { name: 'Remover Mastercard •••• 4444' }));
        await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Remover cartão' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('Este cartão garante a caução.');
    });

    it('sem cartões explica quando ficam guardados', async () => {
        api.get.mockResolvedValue({ data: { data: [] } });
        render(<MetodosPagamento />);

        expect(await screen.findByText(/Ainda não tens cartões guardados/)).toBeInTheDocument();
    });

    it('avisa sem partir a página quando o Stripe falha', async () => {
        api.get.mockRejectedValue({ response: { status: 503, data: { message: 'O serviço de pagamentos está indisponível.' } } });
        render(<MetodosPagamento />);

        expect(await screen.findByRole('alert')).toHaveTextContent('O serviço de pagamentos está indisponível.');
        expect(screen.getByRole('heading', { name: 'Métodos de pagamento' })).toBeInTheDocument();
    });
});

describe('lib/pagamentos/cartoes', () => {
    it('formata a marca, o rótulo e a validade', () => {
        expect(brandLabel('amex')).toBe('American Express');
        expect(brandLabel('desconhecida')).toBe('Cartão');
        expect(cardLabel({ brand: 'visa', last4: null })).toBe('Visa');
        expect(cardExpiry({ exp_month: 3, exp_year: 2027 })).toBe('03/2027');
        expect(cardExpiry({ exp_month: null, exp_year: 2027 })).toBeNull();
    });
});
