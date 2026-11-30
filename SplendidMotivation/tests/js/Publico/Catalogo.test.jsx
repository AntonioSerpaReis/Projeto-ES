import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api', () => ({ default: { get: vi.fn() } }));
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }) => children }));

import { catalogParams, PER_PAGE } from '@/Pages/Publico/Catalogo';

const base = { categories: [], maxPrice: 500, start: '', end: '', onlyAvailable: false };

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
