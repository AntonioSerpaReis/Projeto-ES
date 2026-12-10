import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { get: vi.fn() } }));

vi.mock('@/Layouts/StaffLayout', () => ({ default: ({ children }) => children }));
vi.mock('@/Components/Logistica/LeafletRouteMap', () => ({
    default: ({ points, path }) => (
        <div data-testid="mapa">
            {points.map((p) => p.label).join(',')} · {path.length} pontos
        </div>
    ),
}));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import Entregas from '@/Pages/Staff/Entregas';

const props = {
    date: '2026-12-12',
    order: 'hora',
    orders: [
        { value: 'hora', label: 'Por hora marcada' },
        { value: 'otimizada', label: 'Mais curto (respeita horários)' },
        { value: 'distancia', label: 'Mais curto (ignora horários)' },
    ],
    late_stops: 0,
    today: '2026-12-12',
    stats: [{ label: 'Entregas hoje', value: '2', hint: '2 paragens' }],
    stops: [
        { id: 7, order: 1, window: '11:00 – 13:00', type: 'Entrega', status: 'Em rota', number: '#0007', customer: 'Ana', place: 'Portas da Cidade, Ponta Delgada', equipment: 'Coluna ×2', arrival: 'Chegada prevista às 11:00', late: false, leg: '4,9 km · ~10 min desde a paragem anterior' },
        { id: 5, order: 2, window: '15:00 – 17:00', type: 'Recolha', status: 'Agendada', number: '#0005', customer: 'Rui', place: 'Lagoa', equipment: 'Mesa ×1', arrival: null, late: false, leg: null },
    ],
    route: '2 paragens · 30 km · ~40 min de condução · caminho mais curto calculado pelo OpenRouteService',
    map: {
        origin: { name: 'Armazém', latitude: 37.75, longitude: -25.7 },
        path: [[37.75, -25.7], [37.74, -25.66], [37.74, -25.57], [37.75, -25.7]],
        stops: [
            { label: '1', latitude: 37.74, longitude: -25.66, done: false },
            { label: '2', latitude: 37.74, longitude: -25.57, done: false },
        ],
    },
    directions_url: 'https://www.google.com/maps/dir/?api=1',
    upcoming: [{ day: '13 dez', summary: '1 entrega' }],
};

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = vi.fn((name, params) => (params?.delivery ? `/${name}/${params.delivery}?ordem=${params.ordem}` : `/${name}`));
});

describe('Staff · Entregas', () => {
    it('mostra as paragens pela ordem da rota e o mapa com o armazém e as paragens', async () => {
        render(<Entregas {...props} />);

        const items = screen.getAllByRole('listitem').filter((li) => li.textContent.includes('#00'));
        expect(items[0]).toHaveTextContent('#0007 · Ana');
        expect(items[1]).toHaveTextContent('#0005 · Rui');
        expect(screen.getByText('Chegada prevista às 11:00 · 4,9 km · ~10 min desde a paragem anterior')).toBeInTheDocument();
        expect(screen.getByText('Recolha')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Navegar' })).toHaveAttribute('href', '/ops.entregas.show/7?ordem=hora');
        expect(await screen.findByTestId('mapa')).toHaveTextContent('S,1,2 · 4 pontos');
        expect(screen.getByRole('link', { name: 'Abrir no mapa' })).toHaveAttribute('href', props.directions_url);
    });

    it('muda de dia e de ordem e recalcula a rota sem perder as escolhas', async () => {
        const user = userEvent.setup();
        render(<Entregas {...props} />);

        await user.click(screen.getByRole('button', { name: 'Dia seguinte' }));
        expect(router.get).toHaveBeenCalledWith('/ops.entregas', { date: '2026-12-13', ordem: 'hora' }, { preserveScroll: true });

        await user.click(screen.getByRole('button', { name: 'Dia anterior' }));
        expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2026-12-11', ordem: 'hora' }, { preserveScroll: true });

        // Qualquer dia no calendário; "Hoje" fica desativado porque já é hoje.
        fireEvent.change(screen.getByLabelText('Dia'), { target: { value: '2027-01-20' } });
        expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2027-01-20', ordem: 'hora' }, { preserveScroll: true });
        expect(screen.getByRole('button', { name: 'Hoje' })).toBeDisabled();

        await user.selectOptions(screen.getByLabelText('Ordem das paragens'), 'otimizada');
        expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2026-12-12', ordem: 'otimizada' }, { preserveScroll: true });

        await user.click(screen.getByRole('button', { name: 'Recalcular rota' }));
        expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2026-12-12', ordem: 'hora', refresh: 1 }, { preserveScroll: true });
    });

    it('avisa quando há paragens fora da janela', () => {
        const stops = props.stops.map((s, i) => (i === 1 ? { ...s, late: true, arrival: 'Chegada prevista às 17:40' } : s));
        render(<Entregas {...props} order="distancia" stops={stops} late_stops={1} />);

        expect(screen.getByRole('status')).toHaveTextContent('1 paragem fica fora da janela');
        expect(screen.getByRole('status')).toHaveTextContent('Mais curto (respeita horários)');
        expect(screen.getByText('Fora da janela')).toBeInTheDocument();
        expect(screen.getByText('Paragens pelo caminho mais curto (ignora horários)')).toBeInTheDocument();
    });

    it('sem mapa mostra um aviso e sem paragens mostra o estado vazio', () => {
        render(<Entregas {...props} map={null} stops={[]} directions_url={null} />);

        expect(screen.getByText('Mapa indisponível neste momento. As paragens continuam na lista.')).toBeInTheDocument();
        expect(screen.getByText('Não tens entregas atribuídas neste dia.')).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Abrir no mapa' })).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Recalcular rota' })).toBeDisabled();
    });

    describe('Admin (só consulta)', () => {
        const admin = {
            ...props,
            read_only: true,
            collaborators: [
                { id: 3, name: 'Bruno' },
                { id: 4, name: 'Zé' },
            ],
            collaborator: { id: 3, name: 'Bruno' },
        };

        it('mostra o painel do colaborador escolhido, sem o botão de navegar', async () => {
            render(<Entregas {...admin} />);

            expect(screen.getByText(/Só consulta: estás a ver as entregas de Bruno/)).toBeInTheDocument();
            expect(screen.getByLabelText('Colaborador')).toHaveValue('3');
            expect(screen.queryByRole('link', { name: 'Navegar' })).not.toBeInTheDocument();
            expect(screen.getAllByRole('link', { name: 'Ver rota' })).toHaveLength(2);
            expect(await screen.findByTestId('mapa')).toHaveTextContent('S,1,2');
        });

        it('troca de colaborador e mantém-no ao mudar de dia', async () => {
            const user = userEvent.setup();
            render(<Entregas {...admin} />);

            await user.selectOptions(screen.getByLabelText('Colaborador'), '4');
            expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2026-12-12', ordem: 'hora', colaborador: '4' }, { preserveScroll: true });

            await user.click(screen.getByRole('button', { name: 'Dia seguinte' }));
            expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2026-12-13', ordem: 'hora', colaborador: 3 }, { preserveScroll: true });
        });

        it('diz de quem é o painel vazio', () => {
            render(<Entregas {...admin} kind="recolhas" collaborator={{ id: 4, name: 'Zé' }} stops={[]} />);

            expect(screen.getByText('Zé não tem recolhas atribuídas neste dia.')).toBeInTheDocument();
        });

        it('sem colaboradores no Staff não mostra a lista', () => {
            render(<Entregas {...admin} collaborators={[]} collaborator={null} stops={[]} />);

            expect(screen.queryByLabelText('Colaborador')).not.toBeInTheDocument();
            expect(screen.getByText('Ainda não há colaboradores do Staff.')).toBeInTheDocument();
        });
    });
});
