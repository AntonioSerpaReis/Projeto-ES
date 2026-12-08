import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Layouts/AdminLayout', () => ({ default: ({ children }) => children }));
const router = vi.hoisted(() => ({ get: vi.fn(), visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ Head: () => null, router }));
const api = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('@/lib/api', async (importOriginal) => ({ ...(await importOriginal()), default: api }));

import Disponibilidade from '@/Pages/Admin/Disponibilidade';

const props = {
    categories: [
        { id: 1, name: 'Som' },
        { id: 2, name: 'Iluminação' },
    ],
    equipment: [
        { id: 10, name: 'Coluna', category_id: 1, stock_total: 6, is_active: true },
        { id: 20, name: 'Moving Head', category_id: 2, stock_total: 4, is_active: true },
    ],
    filters: { categoria: null, equipamento: 10 },
};

const calendar = {
    equipment: { id: 10, name: 'Coluna', stock_total: 6, is_active: true },
    days: [
        { date: '2026-12-12', stock: 6, reserved: 6, maintenance: 0, available: 0 },
        { date: '2026-12-13', stock: 6, reserved: 2, maintenance: 1, available: 3 },
    ],
    events: [
        { type: 'reservation', id: 48, title: '#0048 · Ana', status: 'confirmed', start: '2026-12-12', end: '2026-12-13', quantity: 2 },
        { type: 'maintenance', id: 7, title: 'Manutenção · Ecrã', status: 'in_progress', start: '2026-12-13', end: '2026-12-13', quantity: 1 },
    ],
};

describe('Admin · Disponibilidade', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-12-07T12:00:00Z'));
        api.get.mockReset().mockResolvedValue({ data: calendar });
        router.get.mockReset();
        globalThis.route = vi.fn((name, params) => `/${name}${params ? `/${params}` : ''}`);
    });
    afterEach(() => vi.useRealTimers());

    it('pede a ocupação do mês visível uma só vez e mostra as unidades livres e os eventos', async () => {
        const { container } = render(<Disponibilidade {...props} />);

        await waitFor(() => expect(api.get).toHaveBeenCalledWith('/admin/equipamentos/10/calendario', { params: { from: '2026-11-30', to: '2027-01-03' } }));
        expect(await screen.findByText('0/6 livres')).toBeInTheDocument();
        expect(screen.getByText('3/6 livres')).toHaveClass('text-amber-200');
        expect(container.querySelector('[data-date="2026-12-12"]')).toHaveClass('bg-red-500/15');
        expect(screen.getAllByText('#0048 · Ana · 2 un.').length).toBeGreaterThan(0);
        expect(screen.getAllByText('Manutenção · Ecrã · 1 un.').length).toBeGreaterThan(0);
        expect(api.get).toHaveBeenCalledTimes(1);
    });

    it('filtra por categoria e por equipamento pelo URL', async () => {
        render(<Disponibilidade {...props} />);

        await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Categoria' }), '2');
        expect(router.get).toHaveBeenLastCalledWith('/admin.disponibilidade', { categoria: 2 }, expect.any(Object));

        await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Equipamento' }), '20');
        expect(router.get).toHaveBeenLastCalledWith('/admin.disponibilidade', { equipamento: 20 }, expect.any(Object));
    });

    it('avisa quando a API falha', async () => {
        api.get.mockReset().mockRejectedValue({ response: { data: { message: 'Erro do servidor.' } } });
        render(<Disponibilidade {...props} />);

        expect(await screen.findByRole('alert')).toHaveTextContent('Erro do servidor.');
    });
});
