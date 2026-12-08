import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Layouts/AdminLayout', () => ({ default: ({ children }) => children }));
const router = vi.hoisted(() => ({ get: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ Head: () => null, router }));
const api = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@/lib/api', async (importOriginal) => ({ ...(await importOriginal()), default: api }));

import Acertos from '@/Pages/Admin/Acertos';

const disputed = {
    reservation_id: 48,
    order_reference: '#0048',
    client_name: 'Ana Ribeiro',
    status: 'disputed',
    payment_method_label: 'Visa •••• 4242',
    deposit: 100,
    late_fee: 30,
    damage_fee: 120,
    contest_deadline: null,
    dispute_reason: 'O risco já existia.',
    damages: [{ equipment_name: 'Painel LED', quantity: 1, damage_type: 'Dano físico', notes: 'Canto partido.', severity: 'high', photos: ['https://exemplo.pt/p.jpg'] }],
};

describe('Admin · Acertos', () => {
    beforeEach(() => {
        api.post.mockReset();
        router.get.mockReset();
        router.reload.mockReset();
        globalThis.route = vi.fn((name) => `/${name}`);
    });

    it('lista os acertos e filtra por estado', async () => {
        render(<Acertos settlements={[disputed]} counts={{ review: 0, proposed: 0, disputed: 1, settled: 0 }} filters={{ status: '' }} />);

        expect(screen.getByRole('cell', { name: 'Ana Ribeiro' })).toBeInTheDocument();
        await userEvent.click(screen.getByRole('tab', { name: 'Contestados (1)' }));

        expect(router.get).toHaveBeenCalledWith('/admin.acertos', { status: 'disputed' }, expect.any(Object));
    });

    it('decide uma contestação baixando os danos', async () => {
        api.post.mockResolvedValue({ data: {} });
        render(<Acertos settlements={[disputed]} counts={{ review: 0, proposed: 0, disputed: 1, settled: 0 }} filters={{ status: '' }} />);

        await userEvent.click(screen.getByRole('button', { name: 'Decidir' }));
        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByText(/O risco já existia/)).toBeInTheDocument();
        expect(within(dialog).getByRole('img', { name: /Fotografia 1/ })).toBeInTheDocument();

        const damage = within(dialog).getByLabelText(/Danos \(máx/);
        await userEvent.clear(damage);
        await userEvent.type(damage, '0');
        await userEvent.type(within(dialog).getByLabelText(/Nota para o cliente/), 'O risco já existia.');
        await userEvent.click(within(dialog).getByRole('button', { name: 'Decidir' }));

        expect(api.post).toHaveBeenCalledWith('/admin/acertos/48/decisao', { late_fee: 30, damage_fee: 0, note: 'O risco já existia.' });
        expect(router.reload).toHaveBeenCalled();
    });

    it('mostra a taxa de atraso calculada pelo sistema quando a do Staff passa dela', async () => {
        const review = { ...disputed, status: 'review', dispute_reason: null, late_fee: 300, suggested_late_fee: 36 };
        render(<Acertos settlements={[review]} counts={{ review: 1, proposed: 0, disputed: 0, settled: 0 }} filters={{ status: '' }} />);

        await userEvent.click(screen.getByRole('button', { name: 'Rever' }));
        const dialog = await screen.findByRole('dialog');

        expect(within(dialog).getByText(/acima da calculada pelo sistema: €36,00/)).toBeInTheDocument();
    });
});
