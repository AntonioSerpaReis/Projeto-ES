import { render, screen } from '@testing-library/react';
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
    days: [
        { value: '2026-12-12', label: 'Hoje · 12 dez' },
        { value: '2026-12-13', label: 'Amanhã · 13 dez' },
    ],
    stats: [{ label: 'Entregas hoje', value: '2', hint: '2 paragens' }],
    stops: [
        { id: 7, order: 1, window: '11:00 – 13:00', type: 'Entrega', status: 'Em rota', number: '#0007', customer: 'Ana', place: 'Portas da Cidade, Ponta Delgada', equipment: 'Coluna ×2', leg: '4,9 km · ~10 min desde a paragem anterior' },
        { id: 5, order: 2, window: '09:00 – 11:00', type: 'Entrega', status: 'Agendada', number: '#0005', customer: 'Rui', place: 'Lagoa', equipment: 'Mesa ×1', leg: null },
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
    globalThis.route = vi.fn((name, id) => (id ? `/${name}/${id}` : `/${name}`));
});

describe('Staff · Entregas', () => {
    it('mostra as paragens pela ordem da rota e o mapa com o armazém e as paragens', async () => {
        render(<Entregas {...props} />);

        const items = screen.getAllByRole('listitem').filter((li) => li.textContent.includes('Entrega'));
        expect(items[0]).toHaveTextContent('#0007 · Ana');
        expect(items[1]).toHaveTextContent('#0005 · Rui');
        expect(screen.getByText('4,9 km · ~10 min desde a paragem anterior')).toBeInTheDocument();
        expect(await screen.findByTestId('mapa')).toHaveTextContent('S,1,2 · 4 pontos');
        expect(screen.getByRole('link', { name: 'Abrir no mapa' })).toHaveAttribute('href', props.directions_url);
    });

    it('muda de dia e recalcula a rota', async () => {
        const user = userEvent.setup();
        render(<Entregas {...props} />);

        await user.selectOptions(screen.getByLabelText('Dia'), '2026-12-13');
        expect(router.get).toHaveBeenCalledWith('/ops.entregas', { date: '2026-12-13' }, { preserveScroll: true });

        await user.click(screen.getByRole('button', { name: 'Recalcular rota' }));
        expect(router.get).toHaveBeenLastCalledWith('/ops.entregas', { date: '2026-12-12', refresh: 1 }, { preserveScroll: true });
    });

    it('sem mapa mostra um aviso e sem paragens mostra o estado vazio', () => {
        render(<Entregas {...props} map={null} stops={[]} directions_url={null} />);

        expect(screen.getByText('Mapa indisponível neste momento. As paragens continuam na lista.')).toBeInTheDocument();
        expect(screen.getByText('Não tens entregas atribuídas neste dia.')).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Abrir no mapa' })).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Recalcular rota' })).toBeDisabled();
    });
});
