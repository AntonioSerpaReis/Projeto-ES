import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api } = vi.hoisted(() => ({ api: { get: vi.fn() } }));

vi.mock('@/lib/api', () => ({ default: api }));
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import Catalogo, { catalogParams, PER_PAGE } from '@/Pages/Publico/Catalogo';

const base = { categories: [], maxPrice: 500, start: '', end: '', onlyAvailable: false };

const catalog = {
    total_found: 2,
    current_page: 1,
    last_page: 1,
    items: [
        { id: 1, slug: 'coluna', name: 'Coluna', daily_rate: 120, stock_total: 2, specs: null, category: { name: 'Som' } },
        { id: 2, slug: 'barra', name: 'Barra LED', daily_rate: 45, stock_total: 5, specs: null, category: { name: 'Iluminação' } },
    ],
};
const categories = [
    { id: 1, slug: 'som', name: 'Som' },
    { id: 2, slug: 'iluminacao', name: 'Iluminação' },
];

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = vi.fn((name, slug) => `/catalogo/${slug ?? ''}`);
    api.get.mockResolvedValue({ data: { total_found: 1, current_page: 1, last_page: 1, items: [catalog.items[0]] } });
});

describe('Catalogo (filtros)', () => {
    it('não pede à API ao abrir: a primeira página vem do servidor', () => {
        render(<Catalogo categories={categories} catalog={catalog} />);

        expect(screen.getByText('2 equipamentos encontrados')).toBeInTheDocument();
        expect(api.get).not.toHaveBeenCalled();
    });

    it('aplica a categoria e o preço sem ser preciso carregar em "Aplicar filtros"', async () => {
        render(<Catalogo categories={categories} catalog={catalog} />);

        await userEvent.click(screen.getByLabelText('Som'));
        fireEvent.change(screen.getByLabelText('PREÇO MÁXIMO / DIA'), { target: { value: '150' } });

        await waitFor(() =>
            expect(api.get).toHaveBeenLastCalledWith(
                '/catalogo',
                expect.objectContaining({ params: expect.objectContaining({ category: ['som'], max_price: 150, page: 1 }) }),
            ),
        );
        expect(await screen.findByText('1 equipamento encontrado')).toBeInTheDocument();
    });
});

describe('catalogParams', () => {
    it('envia só a página, o tamanho e a ordenação sem filtros', () => {
        expect(catalogParams({ applied: base, search: '  ', sort: 'most_popular', page: 1 })).toEqual({
            page: 1,
            per_page: PER_PAGE,
            sort_by: 'most_popular',
        });
    });

    it('junta categorias, preço máximo, pesquisa e período com disponibilidade', () => {
        const applied = { categories: ['som', 'iluminacao'], maxPrice: 300, start: '2026-12-12', end: '2026-12-15', onlyAvailable: true };

        expect(catalogParams({ applied, search: 'coluna', sort: 'price_asc', page: 2 })).toEqual({
            page: 2,
            per_page: PER_PAGE,
            sort_by: 'price_asc',
            search: 'coluna',
            category: ['som', 'iluminacao'],
            max_price: 300,
            start_date: '2026-12-12',
            end_date: '2026-12-15',
            available_only: true,
        });
    });

    it('ignora o período incompleto e o "só disponíveis" sem datas', () => {
        const applied = { ...base, start: '2026-12-12', onlyAvailable: true };

        expect(catalogParams({ applied, search: '', sort: 'newest', page: 1 })).toEqual({
            page: 1,
            per_page: PER_PAGE,
            sort_by: 'newest',
        });
    });
});
