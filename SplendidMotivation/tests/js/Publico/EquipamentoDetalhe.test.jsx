import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api, router, page } = vi.hoisted(() => ({
    api: { get: vi.fn(), post: vi.fn() },
    router: { reload: vi.fn() },
    page: { props: { auth: { user: { id: 4, name: 'Cliente' } } } },
}));

vi.mock('@/lib/api', async () => ({ ...(await vi.importActual('@/lib/api')), default: api }));
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }) => children }));
vi.mock('@/Components/Equipamentos/AvailabilityCalendar', () => ({ default: () => null }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router,
    usePage: () => page,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import EquipamentoDetalhe from '@/Pages/Publico/EquipamentoDetalhe';

const equipment = {
    id: 5,
    name: 'Barra LED PAR',
    slug: 'barra-led-par',
    daily_rate: 25,
    security_deposit: 100,
    stock_total: 4,
    is_active: true,
    rentals_count: 0,
    photos: [],
    specs: null,
    free_by_day: {},
    category: { name: 'Iluminação', slug: 'iluminacao' },
};

function renderPage() {
    return render(<EquipamentoDetalhe equipment={equipment} />);
}

beforeEach(() => {
    vi.clearAllMocks();
    page.props.auth.user = { id: 4, name: 'Cliente' };
    globalThis.route = vi.fn((name) => `/${name}`);
    api.get.mockResolvedValue({ data: { available_quantity: 3 } });
});

describe('EquipamentoDetalhe · adicionar ao carrinho', () => {
    it('envia o equipamento, as datas e a quantidade para POST /carrinho', async () => {
        api.post.mockResolvedValue({ data: {} });
        renderPage();
        await screen.findByText(/3 unidades em stock/);

        await userEvent.click(screen.getByRole('button', { name: 'Adicionar ao carrinho' }));

        expect(api.post).toHaveBeenCalledWith('/carrinho', {
            equipment_id: 5,
            quantity: 1,
            start_date: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/),
            end_date: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/),
        });
        expect(await screen.findByText(/Equipamento adicionado ao carrinho\./)).toHaveAttribute('role', 'status');
        expect(screen.getByRole('link', { name: 'Ver carrinho' })).toHaveAttribute('href', '/carrinho');
        expect(router.reload).toHaveBeenCalledWith({ only: ['cart_count'] });
    });

    it('mostra o erro do servidor quando não consegue adicionar', async () => {
        api.post.mockRejectedValue({ response: { data: { message: 'Sem stock suficiente para estas datas.' } } });
        renderPage();
        await screen.findByText(/3 unidades em stock/);

        await userEvent.click(screen.getByRole('button', { name: 'Adicionar ao carrinho' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('Sem stock suficiente para estas datas.');
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('sem sessão mostra "Entrar para reservar" e não chama a API do carrinho', async () => {
        page.props.auth.user = null;
        renderPage();

        expect(screen.getByRole('link', { name: 'Entrar para reservar' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Adicionar ao carrinho' })).not.toBeInTheDocument();
        await waitFor(() => expect(api.get).toHaveBeenCalled());
        expect(api.post).not.toHaveBeenCalled();
    });
});

describe('EquipamentoDetalhe · datas no calendário', () => {
    it('mostra o período escolhido e "Limpar datas" desativa a reserva até escolher outra vez', async () => {
        renderPage();
        await screen.findByText(/3 unidades em stock/);

        expect(screen.getByText('Datas do aluguer')).toBeInTheDocument();
        expect(screen.getByText(/· 3 dias$/)).toBeInTheDocument();
        expect(screen.queryByLabelText('Data de início')).not.toBeInTheDocument();

        await userEvent.click(screen.getByRole('button', { name: 'Limpar datas' }));

        expect(screen.getByText('Escolhe o dia de início no calendário')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Adicionar ao carrinho' })).toBeDisabled();
    });
});
