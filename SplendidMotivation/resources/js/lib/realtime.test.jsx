import { act, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { page, channel, EchoMock } = vi.hoisted(() => {
    const channel = { handlers: {}, listen: vi.fn(), stopListening: vi.fn() };
    channel.listen.mockImplementation((event, cb) => {
        channel.handlers[event] = cb;
        return channel;
    });
    const EchoMock = vi.fn(function () {
        this.private = vi.fn(() => channel);
    });
    return { page: { props: {} }, channel, EchoMock };
});

vi.mock('laravel-echo', () => ({ default: EchoMock }));
vi.mock('pusher-js', () => ({ default: vi.fn() }));
vi.mock('@/lib/api', () => ({ default: { post: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

function Bell({ override = null }) {
    const count = useUnreadNotifications(override);
    return <span data-testid="bell">{count}</span>;
}

const realtime = { key: 'test-key', host: 'localhost', port: 8080, scheme: 'http' };

let useUnreadNotifications;
let prependNotification;

beforeEach(async () => {
    vi.resetModules();
    channel.handlers = {};
    channel.listen.mockClear();
    channel.stopListening.mockClear();
    ({ useUnreadNotifications, prependNotification } = await import('@/lib/realtime'));
});

describe('realtime', () => {
    it('o sino sobe quando chega uma notificação ao canal privado do utilizador', () => {
        page.props = { auth: { user: { id: 5 } }, notifications_unread: 2, realtime };
        const { rerender, unmount } = render(<Bell />);
        expect(screen.getByTestId('bell')).toHaveTextContent('2');

        const echo = EchoMock.mock.instances[EchoMock.mock.instances.length - 1];
        expect(echo.private).toHaveBeenCalledWith('App.Models.User.5');
        expect(EchoMock).toHaveBeenLastCalledWith(expect.objectContaining({ broadcaster: 'reverb', key: 'test-key', wsHost: 'localhost', wsPort: 8080, forceTLS: false }));

        act(() => channel.handlers['.notification.created']({ notification: { id: 1 }, unread_count: 3 }));
        expect(screen.getByTestId('bell')).toHaveTextContent('3');

        // Valor novo do servidor (ex.: marcou como lida) ganha ao do WebSocket.
        page.props = { ...page.props, notifications_unread: 0 };
        rerender(<Bell />);
        expect(screen.getByTestId('bell')).toHaveTextContent('0');

        unmount();
        expect(channel.stopListening).toHaveBeenCalledWith('.notification.created', expect.any(Function));
    });

    it('visitantes não abrem o WebSocket', () => {
        page.props = { auth: { user: null }, notifications_unread: 0, realtime: null };
        render(<Bell />);

        expect(channel.listen).not.toHaveBeenCalled();
    });

    it('prependNotification junta no início e não repete', () => {
        const list = [{ id: 1 }];

        expect(prependNotification(list, { id: 2 })).toEqual([{ id: 2 }, { id: 1 }]);
        expect(prependNotification(list, { id: 1 })).toBe(list);
        expect(prependNotification(list, undefined)).toBe(list);
    });
});
