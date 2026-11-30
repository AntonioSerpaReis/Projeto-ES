import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { api, router } = vi.hoisted(() => ({
    api: { post: vi.fn(), put: vi.fn(), delete: vi.fn() },
    router: { reload: vi.fn(), post: vi.fn() },
}));

vi.mock('@/lib/api', () => ({
    default: api,
    errorMessage: (error, fallback) => error?.response?.data?.message ?? fallback,
}));
vi.mock('@inertiajs/react', () => ({ router }));

import {
    CategoryFormModal,
    DeleteCategoryModal,
    DeleteEquipmentModal,
    EquipmentFormModal,
    equipmentPayload,
} from './InventoryModals';

const categories = [
    { id: 1, name: 'Som', count: 2, is_visible: true },
    { id: 2, name: 'Iluminação', count: 0, is_visible: true },
];

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = vi.fn((name, id) => `/admin/inventario/${id}/fotos`);
});

describe('CategoryFormModal', () => {
    it('cria a categoria pela API e recarrega o inventário', async () => {
        api.post.mockResolvedValue({ data: { id: 3 } });
        const onSaved = vi.fn();
        const onClose = vi.fn();
        render(<CategoryFormModal show category={null} onClose={onClose} onSaved={onSaved} />);

        await userEvent.type(await screen.findByPlaceholderText('Ex.: Som profissional'), 'Efeitos');
        await userEvent.click(screen.getByRole('button', { name: 'Criar categoria' }));

        await waitFor(() => expect(onSaved).toHaveBeenCalledWith('Categoria criada.'));
        expect(api.post).toHaveBeenCalledWith('/categorias', { name: 'Efeitos', description: null, is_visible: true });
        expect(router.reload).toHaveBeenCalled();
        expect(onClose).toHaveBeenCalled();
    });
});

describe('EquipmentFormModal', () => {
    it('mostra os erros de validação devolvidos pela API (422)', async () => {
        api.put.mockRejectedValue({
            response: { status: 422, data: { message: 'A referência já existe.', errors: { reference: ['A referência já existe.'] } } },
        });
        const equipment = {
            id: 7, name: 'Coluna', category_id: 1, reference: 'REF-1', daily_rate: 120, security_deposit: 150,
            stock_total: 6, is_active: true, dimensions: null, weight: null, description: null,
        };
        render(<EquipmentFormModal show equipment={equipment} categories={categories} onClose={() => {}} />);

        await userEvent.click(await screen.findByRole('button', { name: 'Guardar alterações' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('A referência já existe.');
        expect(api.put).toHaveBeenCalledWith('/catalogo/7', expect.objectContaining({ category_id: 1, daily_rate: 120, is_active: true }));
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('converte o formulário no corpo do contrato (EquipmentInput)', () => {
        expect(
            equipmentPayload({
                name: ' Coluna ', category_id: '2', reference: '', daily_rate: '95.5', security_deposit: '',
                stock_total: '3', is_active: false, dimensions: '', weight: '28', description: '',
            }),
        ).toEqual({
            name: 'Coluna', category_id: 2, reference: null, daily_rate: 95.5, security_deposit: 0,
            stock_total: 3, is_active: false, dimensions: null, weight: 28, description: null,
        });
    });
});

describe('DeleteCategoryModal', () => {
    it('move os equipamentos para outra categoria antes de eliminar', async () => {
        api.put.mockResolvedValue({ data: {} });
        api.delete.mockResolvedValue({ data: {} });
        const equipment = [
            { id: 10, category_id: 1 },
            { id: 11, category_id: 1 },
            { id: 12, category_id: 2 },
        ];
        render(<DeleteCategoryModal category={categories[0]} categories={categories} equipment={equipment} onClose={() => {}} />);

        const submit = await screen.findByRole('button', { name: 'Eliminar categoria' });
        expect(submit).toBeDisabled();

        await userEvent.selectOptions(screen.getByRole('combobox'), '2');
        await userEvent.click(submit);

        await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/categorias/1'));
        expect(api.put).toHaveBeenCalledTimes(2);
        expect(api.put).toHaveBeenCalledWith('/catalogo/10', { category_id: 2 });
        expect(api.put).toHaveBeenCalledWith('/catalogo/11', { category_id: 2 });
    });
});

describe('DeleteEquipmentModal', () => {
    it('não deixa eliminar com reservas futuras', async () => {
        const equipment = {
            id: 1,
            name: 'Coluna Line Array 2000W',
            upcoming_reservations: { count: 1, first: { id: 418, start_date: '2026-12-12', end_date: '2026-12-15' } },
        };
        render(<DeleteEquipmentModal equipment={equipment} onClose={() => {}} />);

        expect(await screen.findByText(/#0418, 12 – 15 dez 2026/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Eliminar' })).toBeDisabled();
    });

    it('desativa pela API quando não há reservas futuras', async () => {
        api.delete.mockResolvedValue({ data: { message: 'Equipamento desativado com sucesso.' } });
        const onSaved = vi.fn();
        render(<DeleteEquipmentModal equipment={{ id: 5, name: 'Mesa', upcoming_reservations: null }} onClose={() => {}} onSaved={onSaved} />);

        await userEvent.click(await screen.findByRole('button', { name: 'Eliminar' }));

        await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/catalogo/5'));
        expect(onSaved).toHaveBeenCalledWith('Equipamento desativado com sucesso.');
    });
});
