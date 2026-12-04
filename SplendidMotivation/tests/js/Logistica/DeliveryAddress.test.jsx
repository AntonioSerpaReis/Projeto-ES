import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api } = vi.hoisted(() => ({ api: { get: vi.fn() } }));

vi.mock('@/lib/api', async () => ({ ...(await vi.importActual('@/lib/api')), default: api }));
// O Leaflet não corre no jsdom: o mapa é substituído por um marcador simples.
vi.mock('@/Components/Logistica/DeliveryMap', () => ({
    default: ({ route }) => <div data-testid="mapa">{route.geometry.length} pontos</div>,
}));

import DeliveryAddress from '@/Components/Logistica/DeliveryAddress';

const portas = {
    label: 'Portas da Cidade', place: '9545 Ponta Delgada', address: 'Portas da Cidade',
    postal_code: '9545', city: 'Ponta Delgada', latitude: 37.7395, longitude: -25.6685,
};
const parque = { ...portas, label: 'Parque Urbano', place: 'Ponta Delgada', address: 'Parque Urbano', postal_code: null, latitude: 37.75, longitude: -25.65 };
const route = {
    origin: { name: 'Armazém', latitude: 37.756, longitude: -25.704 },
    destination: { latitude: 37.7395, longitude: -25.6685 },
    distance_km: 4.9, duration_min: 10, geometry: [[37.756, -25.704], [37.7395, -25.6685]], steps: [],
};

const onChange = vi.fn();
const lastPlace = () => onChange.mock.lastCall?.[0];

function Harness() {
    const [place, setPlace] = useState(null);
    const change = (next) => {
        onChange(next);
        setPlace(next);
    };

    return (
        <DeliveryAddress value={place} onChange={change} deliveryFee={30}>
            <p>horários</p>
        </DeliveryAddress>
    );
}

beforeEach(() => {
    vi.clearAllMocks();
});

describe('DeliveryAddress', () => {
    it('só pesquisa ao carregar em Enter e mostra a rota da morada escolhida', async () => {
        api.get.mockImplementation((url) =>
            Promise.resolve({ data: url === '/mapas/moradas' ? { results: [portas] } : route }),
        );
        const user = userEvent.setup();
        render(<Harness />);

        await user.type(screen.getByPlaceholderText('Pesquisar morada ou local'), 'Portas da Cidade');
        expect(api.get).not.toHaveBeenCalled(); // nada de pesquisa enquanto se escreve
        expect(screen.getByText('Indica a morada para calcular a distância')).toBeInTheDocument();

        await user.keyboard('{Enter}');
        expect(api.get).toHaveBeenCalledWith('/mapas/moradas', { params: { q: 'Portas da Cidade' } });

        await user.click(await screen.findByRole('button', { name: /Portas da Cidade/ }));
        expect(api.get).toHaveBeenLastCalledWith('/mapas/rota', { params: { latitude: 37.7395, longitude: -25.6685 } });

        expect(await screen.findByText('4,9 km desde o armazém · ~10 min')).toBeInTheDocument();
        expect(await screen.findByTestId('mapa')).toHaveTextContent('2 pontos');
        expect(screen.getByText('Taxa de entrega e recolha: €30,00')).toBeInTheDocument();
        expect(screen.queryByLabelText('Código postal do local')).not.toBeInTheDocument();
        expect(lastPlace()).toMatchObject({ address: 'Portas da Cidade', postal_code: '9545', latitude: 37.7395 });
    });

    it('pede o código postal quando o local não o tem e mantém o campo visível', async () => {
        api.get.mockImplementation((url) =>
            Promise.resolve({ data: url === '/mapas/moradas' ? { results: [parque] } : route }),
        );
        const user = userEvent.setup();
        render(<Harness />);

        await user.type(screen.getByPlaceholderText('Pesquisar morada ou local'), 'Parque Urbano');
        await user.click(screen.getByRole('button', { name: 'Procurar morada' }));
        await user.click(await screen.findByRole('button', { name: /Parque Urbano/ }));

        const postal = screen.getByLabelText('Código postal do local');
        await user.type(postal, '9500-000');

        expect(lastPlace().postal_code).toBe('9500-000');
        expect(screen.getByLabelText('Código postal do local')).toBeInTheDocument();
    });

    it('avisa quando não há resultados e quando o serviço de mapas falha', async () => {
        api.get
            .mockResolvedValueOnce({ data: { results: [] } })
            .mockRejectedValueOnce({ response: { status: 503, data: { message: 'A pesquisa de moradas está indisponível neste momento.' } } });
        const user = userEvent.setup();
        render(<Harness />);

        const input = screen.getByPlaceholderText('Pesquisar morada ou local');
        await user.type(input, 'Rua Inexistente{Enter}');
        expect(await screen.findByText(/Não encontrámos essa morada nos Açores/)).toBeInTheDocument();

        await user.type(input, ' 2{Enter}');
        expect(await screen.findByRole('alert')).toHaveTextContent('A pesquisa de moradas está indisponível neste momento.');
    });

    it('se a rota falhar, a morada fica escolhida e aparece a mensagem', async () => {
        api.get
            .mockResolvedValueOnce({ data: { results: [portas] } })
            .mockRejectedValueOnce({ response: { status: 503, data: { message: 'Não foi possível calcular a rota agora. A entrega continua disponível.' } } });
        const user = userEvent.setup();
        render(<Harness />);

        await user.type(screen.getByPlaceholderText('Pesquisar morada ou local'), 'Portas{Enter}');
        await user.click(await screen.findByRole('button', { name: /Portas da Cidade/ }));

        await waitFor(() => expect(screen.getByText('Não foi possível calcular a rota agora. A entrega continua disponível.')).toBeInTheDocument());
        expect(screen.queryByTestId('mapa')).not.toBeInTheDocument();
        expect(lastPlace()).toMatchObject({ address: 'Portas da Cidade' });
    });
});
