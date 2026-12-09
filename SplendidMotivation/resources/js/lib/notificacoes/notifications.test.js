import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api', () => ({ default: { patch: vi.fn(), post: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn(), visit: vi.fn() } }));

import api from '@/lib/api';
import { router } from '@inertiajs/react';
import { markAllNotificationsRead, markNotificationRead, openNotification } from './notifications';

/** Estado da lista como o useState do React: setItems recebe uma função que transforma a lista. */
function state(initial) {
    let items = initial;
    const setItems = vi.fn((update) => {
        items = update(items);
    });
    return { setItems, get: () => items };
}

const lista = () => [
    { id: 1, read: false, action: { href: '/reservas/1' } },
    { id: 2, read: false, action: { href: '/reservas/2' } },
    { id: 3, read: true, action: { href: '/reservas/3' } },
];

beforeEach(() => {
    vi.clearAllMocks();
});

describe('markNotificationRead', () => {
    it('marca logo no ecrã, chama a API e atualiza o sino', async () => {
        api.patch.mockResolvedValue({});
        const s = state(lista());

        await markNotificationRead(1, s.get(), s.setItems);

        expect(s.get().map((n) => n.read)).toEqual([true, false, true]);
        expect(api.patch).toHaveBeenCalledWith('/notificacoes/1/ler');
        expect(router.reload).toHaveBeenCalledWith({ only: ['notifications_unread'] });
    });

    it('se a API falhar volta a pôr por ler e não mexe no sino', async () => {
        api.patch.mockRejectedValue(new Error('rede'));
        const s = state(lista());

        await markNotificationRead(1, s.get(), s.setItems);

        expect(s.get().map((n) => n.read)).toEqual([false, false, true]);
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('não faz nada se já estiver lida ou não existir', async () => {
        const s = state(lista());

        await markNotificationRead(3, s.get(), s.setItems);
        await markNotificationRead(99, s.get(), s.setItems);

        expect(api.patch).not.toHaveBeenCalled();
        expect(s.setItems).not.toHaveBeenCalled();
    });
});

describe('markAllNotificationsRead', () => {
    it('marca todas, chama a API uma vez e atualiza o sino', async () => {
        api.post.mockResolvedValue({});
        const s = state(lista());

        await markAllNotificationsRead(s.get(), s.setItems);

        expect(s.get().every((n) => n.read)).toBe(true);
        expect(api.post).toHaveBeenCalledTimes(1);
        expect(api.post).toHaveBeenCalledWith('/notificacoes/ler-todas');
        expect(router.reload).toHaveBeenCalledTimes(1);
    });

    it('se a API falhar só volta atrás nas que estavam por ler', async () => {
        api.post.mockRejectedValue(new Error('rede'));
        const s = state(lista());

        await markAllNotificationsRead(s.get(), s.setItems);

        // a 3 já estava lida antes e continua lida
        expect(s.get().map((n) => n.read)).toEqual([false, false, true]);
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('não chama a API se não houver nada por ler', async () => {
        const s = state(lista().map((n) => ({ ...n, read: true })));

        await markAllNotificationsRead(s.get(), s.setItems);

        expect(api.post).not.toHaveBeenCalled();
    });
});

describe('openNotification', () => {
    it('marca como lida antes de abrir a encomenda', async () => {
        const calls = [];
        api.patch.mockImplementation(async () => calls.push('patch'));
        router.visit.mockImplementation(() => calls.push('visit'));
        const s = state(lista());

        await openNotification(s.get()[0], s.setItems);

        expect(calls).toEqual(['patch', 'visit']);
        expect(router.visit).toHaveBeenCalledWith('/reservas/1');
        expect(s.get()[0].read).toBe(true);
        expect(router.reload).not.toHaveBeenCalled(); // um reload a meio cancelava a navegação
    });

    it('abre na mesma se a API falhar', async () => {
        api.patch.mockRejectedValue(new Error('rede'));
        const s = state(lista());

        await openNotification(s.get()[1], s.setItems);

        expect(router.visit).toHaveBeenCalledWith('/reservas/2');
    });

    it('uma notificação já lida abre sem chamar a API', async () => {
        const s = state(lista());

        await openNotification(s.get()[2], s.setItems);

        expect(api.patch).not.toHaveBeenCalled();
        expect(router.visit).toHaveBeenCalledWith('/reservas/3');
    });
});
