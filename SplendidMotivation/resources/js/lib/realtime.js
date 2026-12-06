import api from '@/lib/api';
import { usePage } from '@inertiajs/react';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect, useRef, useState } from 'react';

/**
 * Tempo real pelo WebSocket (Laravel Reverb + Echo). Cada utilizador autenticado ouve o seu canal
 * privado `App.Models.User.{id}` (routes/channels.php), onde chegam:
 * - `notification.created` → { notification, unread_count } (notificação nova, para a lista e o sino);
 * - `reservation.updated` → { reservation_id, status, event } (a reserva mudou de estado).
 *
 * Se o Reverb não estiver configurado ou estiver em baixo, nada parte: as páginas mostram os dados
 * ao recarregar, como antes.
 */
let echo = null;

/**
 * Cliente Echo (um só por página). `config` vem das props partilhadas pelo servidor (`realtime`:
 * key, host, port, scheme); sem ela (visitante ou Reverb desligado) devolve null.
 */
export function getEcho(config) {
    if (echo !== null) return echo;
    if (!config?.key || typeof window === 'undefined') return null;

    window.Pusher = Pusher;
    echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // Autorização do canal privado com a sessão do Auth0 e o token CSRF (como os outros pedidos).
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                api.post('/broadcasting/auth', { socket_id: socketId, channel_name: channel.name }, { baseURL: '/' })
                    .then((response) => callback(null, response.data))
                    .catch((error) => callback(error, null));
            },
        }),
    });

    return echo;
}

/** Ouve um evento no canal do utilizador; devolve a função para deixar de ouvir. */
export function listenToUser(config, userId, event, callback) {
    const client = getEcho(config);
    if (!client || !userId) return () => {};

    const channel = client.private(`App.Models.User.${userId}`);
    channel.listen(`.${event}`, callback);

    return () => channel.stopListening(`.${event}`, callback);
}

/** Hook: chama `handler(payload)` sempre que `event` chega ao canal do utilizador autenticado. */
export function useUserChannel(event, handler) {
    const { auth, realtime } = usePage().props;
    const userId = auth?.user?.id ?? null;
    const latest = useRef(handler);

    useEffect(() => {
        latest.current = handler;
    });

    useEffect(
        () => listenToUser(realtime, userId, event, (payload) => latest.current(payload)),
        // eslint-disable-next-line react-hooks/exhaustive-deps -- a config só muda ao recarregar a página
        [userId, event, realtime?.key],
    );
}

/**
 * Contador do sino: o valor partilhado pelo servidor (`notifications_unread`), atualizado em tempo
 * real. Quando o servidor manda um valor novo (ex.: depois de marcar como lida), esse ganha.
 */
export function useUnreadNotifications(override = null) {
    const shared = usePage().props.notifications_unread ?? 0;
    const [live, setLive] = useState({ base: shared, value: shared });

    useUserChannel('notification.created', (payload) => {
        if (typeof payload?.unread_count === 'number') setLive({ base: shared, value: payload.unread_count });
    });

    return override ?? (live.base === shared ? live.value : shared);
}

/** Junta uma notificação nova ao início da lista (sem repetir se já lá estiver). */
export function prependNotification(list, notification) {
    if (!notification || list.some((n) => n.id === notification.id)) return list;

    return [notification, ...list];
}
