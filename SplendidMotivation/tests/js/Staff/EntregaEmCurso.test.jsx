import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api, router } = vi.hoisted(() => ({ api: { post: vi.fn() }, router: { reload: vi.fn() } }));

vi.mock('@/lib/api', async () => ({ ...(await vi.importActual('@/lib/api')), default: api }));
vi.mock('@/Layouts/StaffLayout', () => ({ default: ({ children }) => children }));
vi.mock('@/Components/Logistica/LeafletRouteMap', () => ({ default: ({ children }) => <div data-testid="mapa">{children}</div> }));
vi.mock('@/Components/ui/Modal', () => ({ default: ({ show, children }) => (show ? <div role="dialog">{children}</div> : null) }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import EntregaEmCurso from '@/Pages/Staff/EntregaEmCurso';

const delivery = {
    id: 42,
    type: 'Recolha',
    order: 'hora',
    back: 'ops.recolhas',
    done: false,
    complete_label: 'Marcar como recolhida',
    items_title: 'A recolher',
    number: '#0042',
    customer: 'Ana',
    phone: '+351912345678',
    note: '',
    stop: 'Recolha · paragem 1 de 2 · janela 18:00–20:00 · Lagoa',
    status: 'Em rota',
    started: true,
    start_label: 'Iniciar recolha',
    eta: { minutes: '12 min', detail: '9 km · chegada às 18:12' },
    items: [
        { name: 'Coluna ×2', checked: false },
        { name: 'Mesa ×1', checked: false },
    ],
    directions: [{ icon: 'flag', text: 'Chegar ao destino', distance: '' }],
    map: null,
    directions_url: 'https://www.google.com/maps/dir/?api=1&destination=37.7,-25.5',
};

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = vi.fn((name) => `/${name}`);
});

describe('Staff · Entrega em curso', () => {
    it('só deixa marcar como recolhida depois de conferir todos os itens', async () => {
        api.post.mockResolvedValueOnce({ data: { message: 'Recolha concluída.' } });
        const user = userEvent.setup();
        render(<EntregaEmCurso delivery={delivery} />);

        expect(screen.getByText('A recolher')).toBeInTheDocument();
        const complete = screen.getByRole('button', { name: 'Marcar como recolhida' });
        expect(complete).toBeDisabled();

        await user.click(screen.getByLabelText('Coluna ×2'));
        await user.click(screen.getByLabelText('Mesa ×1'));
        await user.click(complete);

        expect(api.post).toHaveBeenCalledWith('/staff/entregas/42/concluido');
        expect(await screen.findByText('Recolha concluída.')).toBeInTheDocument();
        expect(router.reload).toHaveBeenCalledWith({ only: ['delivery'] });
    });

    it('antes de sair, inicia a recolha (fica "Em rota" e a equipa é avisada)', async () => {
        api.post.mockResolvedValueOnce({ data: { message: 'Recolha iniciada.' } });
        const user = userEvent.setup();
        render(<EntregaEmCurso delivery={{ ...delivery, started: false, status: 'Agendada' }} />);

        await user.click(screen.getByRole('button', { name: 'Iniciar recolha' }));

        expect(api.post).toHaveBeenCalledWith('/staff/entregas/42/inicio');
        expect(await screen.findByText('Recolha iniciada.')).toBeInTheDocument();
        expect(router.reload).toHaveBeenCalledWith({ only: ['delivery'] });
    });

    it('depois de iniciada já não mostra o botão de iniciar', () => {
        render(<EntregaEmCurso delivery={delivery} />);

        expect(screen.queryByRole('button', { name: 'Iniciar recolha' })).not.toBeInTheDocument();
    });

    it('reporta um problema ao administrador', async () => {
        api.post.mockResolvedValueOnce({ data: { message: 'Problema registado.' } });
        const user = userEvent.setup();
        render(<EntregaEmCurso delivery={delivery} />);

        await user.click(screen.getByRole('button', { name: 'Reportar problema na recolha' }));
        await user.type(screen.getByLabelText('O que aconteceu?'), 'Cliente ausente na morada.');
        await user.click(screen.getByRole('button', { name: 'Enviar ao administrador' }));

        expect(api.post).toHaveBeenCalledWith('/staff/entregas/42/problema', { issue_description: 'Cliente ausente na morada.' });
        expect(await screen.findByText('Problema registado. O administrador vai ser avisado.')).toBeInTheDocument();
    });

    it('paragem já concluída mostra o estado e esconde o botão', () => {
        render(<EntregaEmCurso delivery={{ ...delivery, done: true, status: 'Recolhida' }} />);

        expect(screen.queryByRole('button', { name: 'Marcar como recolhida' })).not.toBeInTheDocument();
        expect(screen.getAllByText('Recolhida').length).toBeGreaterThan(0);
        expect(screen.getByRole('link', { name: /Recolhas/ })).toHaveAttribute('href', '/ops.recolhas');
    });

    it('o Admin só consulta: sem iniciar, concluir nem reportar, e volta ao painel do colaborador', () => {
        render(<EntregaEmCurso delivery={{ ...delivery, started: false, status: 'Agendada', read_only: true, collaborator: 9 }} />);

        expect(screen.getByText('Só consulta: quem inicia e conclui esta recolha é o colaborador atribuído.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Iniciar recolha' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Marcar como recolhida' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Reportar problema na recolha' })).not.toBeInTheDocument();
        expect(screen.getByLabelText('Coluna ×2')).toBeDisabled();
        expect(screen.getByRole('link', { name: 'Ver no mapa' })).toHaveAttribute('href', delivery.directions_url);
        expect(screen.queryByRole('link', { name: 'Iniciar navegação' })).not.toBeInTheDocument();
        expect(globalThis.route).toHaveBeenCalledWith('ops.recolhas', { ordem: 'hora', colaborador: 9 });
        expect(api.post).not.toHaveBeenCalled();
    });
});
