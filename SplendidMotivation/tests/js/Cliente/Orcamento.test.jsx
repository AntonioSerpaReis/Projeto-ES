import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api, router } = vi.hoisted(() => ({ api: { post: vi.fn() }, router: { reload: vi.fn() } }));

vi.mock('@/lib/api', async () => ({ ...(await vi.importActual('@/lib/api')), default: api }));
vi.mock('@/Layouts/AppLayout', () => ({ default: ({ children }) => children }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import Orcamento from '@/Pages/Cliente/Orcamento';

const greeting = 'Olá! Conta-me sobre o teu evento.';
const suggestedPackage = {
    tags: ['Concerto', '300 pessoas'],
    start_date: '2026-12-12',
    end_date: '2026-12-12',
    items: [
        { equipment_id: 1, equipment_name: 'Coluna Line Array 2000W', quantity: 4, daily_rate: 120, line_total: 480, available: true },
        { equipment_id: 2, equipment_name: 'Mesa de Mistura Digital', quantity: 1, daily_rate: 95, line_total: 95, available: true },
    ],
    subtotal_estimated: 575,
    deposit_estimated: 700,
    vat_23: 132.25,
    total_estimated: 707.25,
    within_budget: true,
    note: 'Quatro colunas garantem cobertura uniforme.',
};

function renderPage() {
    return render(<Orcamento greeting={greeting} suggestions={['Reduzir orçamento']} tax_rate={23} />);
}

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = vi.fn((name) => `/${name}`);
});

describe('Orcamento', () => {
    it('envia a mensagem com o histórico e o orçamento e mostra a proposta', async () => {
        api.post.mockResolvedValueOnce({ data: { ai_response_message: 'Recomendo este conjunto.', suggested_package: suggestedPackage } });
        const user = userEvent.setup();
        renderPage();

        await user.type(screen.getByPlaceholderText('Ex.: 1500'), '1.500');
        await user.type(screen.getByLabelText('Mensagem para o assistente'), 'Concerto para 300 pessoas');
        await user.click(screen.getByRole('button', { name: 'Enviar mensagem' }));

        expect(api.post).toHaveBeenCalledWith('/assistente-ia/conversas', {
            message: 'Concerto para 300 pessoas',
            history: [{ role: 'assistant', content: greeting }],
            budget: 1500,
        });

        expect(await screen.findByText('Recomendo este conjunto.')).toBeInTheDocument();
        expect(screen.getByText('Quatro colunas garantem cobertura uniforme.')).toBeInTheDocument();
        expect(screen.getByText('Total estimado (1 dia)')).toBeInTheDocument();
        expect(screen.getByText('€575 + IVA')).toBeInTheDocument();

        const aside = screen.getByRole('complementary');
        expect(within(aside).getByText('Equipamentos (5 unidades)')).toBeInTheDocument();
        expect(within(aside).getByText('€707,25')).toBeInTheDocument();
        expect(within(aside).getByText('Concerto')).toBeInTheDocument();
    });

    it('adiciona o pacote ao carrinho e atualiza o contador', async () => {
        api.post
            .mockResolvedValueOnce({ data: { ai_response_message: 'Aqui está.', suggested_package: suggestedPackage } })
            .mockResolvedValueOnce({ data: { message: 'Pacote adicionado ao carrinho com sucesso.', cart_total_items: 2 } });
        const user = userEvent.setup();
        renderPage();

        await user.type(screen.getByLabelText('Mensagem para o assistente'), 'Concerto{Enter}');
        await user.click(await screen.findByRole('button', { name: 'Adicionar ao carrinho' }));

        expect(api.post).toHaveBeenLastCalledWith('/assistente-ia/adicionar-carrinho', {
            package_items: [
                { equipment_id: 1, quantity: 4, start_date: '2026-12-12', end_date: '2026-12-12' },
                { equipment_id: 2, quantity: 1, start_date: '2026-12-12', end_date: '2026-12-12' },
            ],
        });
        expect(await screen.findByText('Pacote adicionado ao carrinho.')).toBeInTheDocument();
        expect(router.reload).toHaveBeenCalledWith({ only: ['cart_count'] });
    });

    it('mostra um aviso quando a IA está indisponível', async () => {
        api.post.mockRejectedValueOnce({ response: { status: 503, data: { message: 'O assistente está indisponível neste momento.' } } });
        const user = userEvent.setup();
        renderPage();

        await user.type(screen.getByLabelText('Mensagem para o assistente'), 'Olá{Enter}');

        expect(await screen.findByRole('alert')).toHaveTextContent('O assistente está indisponível neste momento.');
        expect(screen.getByRole('button', { name: 'Enviar mensagem' })).toBeDisabled(); // campo vazio
    });

    it('as sugestões preenchem a mensagem e "Nova conversa" recomeça', async () => {
        api.post.mockResolvedValueOnce({ data: { ai_response_message: 'Aqui está.', suggested_package: suggestedPackage } });
        const user = userEvent.setup();
        renderPage();

        await user.click(screen.getByRole('button', { name: 'Reduzir orçamento' }));
        expect(screen.getByLabelText('Mensagem para o assistente')).toHaveValue('Reduzir orçamento');

        await user.click(screen.getByRole('button', { name: 'Enviar mensagem' }));
        await screen.findByText('Aqui está.');

        await user.click(screen.getByRole('button', { name: 'Nova conversa' }));
        await waitFor(() => expect(screen.queryByText('Aqui está.')).not.toBeInTheDocument());
        expect(screen.getByText(greeting)).toBeInTheDocument();
        expect(screen.getByText('A sugestão aparece aqui quando o assistente tiver os detalhes do teu evento.')).toBeInTheDocument();
    });
});
