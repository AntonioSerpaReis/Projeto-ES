import { parseIso, shortDate, toIso } from '@/lib/dates';

/**
 * Passo 2 (Checkout) → passo 3 (Pagamento). Os dados do checkout ficam no sessionStorage do
 * browser até o cliente pagar: é o botão "Pagar" que cria a reserva (POST /checkout, que precisa
 * do método de pagamento) e logo a seguir paga (POST /checkout/pagamento).
 * Nunca se guardam aqui dados do cartão (esses ficam nos campos do Stripe).
 */
const KEY = 'splendid.checkout';

/** Código postal português: 9500 ou 9500-000 (obrigatório na entrega). */
export const POSTAL_CODE = /^\d{4}(-\d{3})?$/;

export function saveCheckout(data) {
    try {
        sessionStorage.setItem(KEY, JSON.stringify(data));
    } catch {
        // sessionStorage indisponível (modo privado): o pagamento pede para voltar ao checkout
    }
}

export function loadCheckout() {
    try {
        return JSON.parse(sessionStorage.getItem(KEY) ?? 'null');
    } catch {
        return null;
    }
}

export function clearCheckout() {
    try {
        sessionStorage.removeItem(KEY);
    } catch {
        // nada a limpar
    }
}

/** Primeira data de início e última data de fim dos itens. */
export function rentalPeriod(items) {
    const starts = items.map((i) => i.start_date).sort();
    const ends = items.map((i) => i.end_date).sort();

    return { start: starts[0] ?? null, end: ends[ends.length - 1] ?? null };
}

function addDays(iso, days) {
    const d = parseIso(iso);
    d.setDate(d.getDate() + days);

    return toIso(d);
}

/** "2026-12-12T09:00:00" (hora local) a partir de uma data ISO e "09:00". */
export function localDateTime(iso, time) {
    return `${iso}T${time}:00`;
}

/** Hora local do browser → ISO 8601 em UTC (o servidor guarda em UTC). */
export function toUtcIso(localIso) {
    return new Date(localIso).toISOString();
}

function slot(iso, from, to) {
    return { value: localDateTime(iso, from), label: `${shortDate(iso)} · ${from}–${to}` };
}

/**
 * Datas em que o cliente pode levantar na sede: do dia de início do aluguer até `daysBefore` dias
 * antes (o servidor valida o mesmo), sem dias que já passaram. `value` é a data proposta:
 * a guardada, se ainda for válida, senão o dia de início.
 */
export function pickupDateRange(items, daysBefore, saved = null, now = new Date()) {
    const { start } = rentalPeriod(items);
    if (!start) return { min: null, max: null, value: null };

    const today = toIso(now);
    const earliest = addDays(start, -daysBefore);
    const min = earliest < today ? today : earliest;
    const valid = saved && saved >= min && saved <= start;

    return { min, max: start, value: valid ? saved : start };
}

/**
 * Janelas de entrega (na véspera ou no dia de início, como o servidor aceita) e de recolha (no fim
 * do aluguer), sem as que já passaram. Seguem para a API em `delivery.scheduled_at` e
 * `delivery.collection_scheduled_at`.
 */
export function deliverySlots(items, now = new Date()) {
    const { start, end } = rentalPeriod(items);
    if (!start) return { delivery: [], collection: [] };

    const future = (s) => new Date(s.value) > now;
    const eve = addDays(start, -1);

    return {
        delivery: [
            slot(eve, '09:00', '11:00'),
            slot(eve, '11:00', '13:00'),
            slot(eve, '14:00', '16:00'),
            slot(eve, '16:00', '18:00'),
            slot(start, '09:00', '11:00'),
            slot(start, '11:00', '13:00'),
        ].filter(future),
        collection: [slot(end, '10:00', '12:00'), slot(end, '14:00', '16:00'), slot(addDays(end, 1), '10:00', '12:00')].filter(future),
    };
}

/** Corpo do POST /api/v1/checkout (schema do pagamentosopenapi_1.yaml). */
export function checkoutPayload(data, paymentMethod) {
    const base = {
        contact_details: {
            name: data.contact.name,
            email: data.contact.email,
            phone: data.contact.phone,
            nif: data.contact.nif,
        },
        delivery_method: data.delivery_method,
        payment_method: paymentMethod,
        terms_accepted: true,
        deposit_authorized: true,
    };

    if (data.delivery_method === 'pickup') {
        return { ...base, pickup_datetime: toUtcIso(localDateTime(data.pickup.date, data.pickup.time)) };
    }


    return {
        ...base,
        delivery: {
            address: data.delivery.address,
            postal_code: data.delivery.postal_code,
            city: data.delivery.city,
            latitude: data.delivery.latitude,
            longitude: data.delivery.longitude,
            scheduled_at: toUtcIso(data.delivery.scheduled_at),
            collection_scheduled_at: data.delivery.collection_scheduled_at ? toUtcIso(data.delivery.collection_scheduled_at) : null,
            notes: data.delivery.assembly ? 'Pedido de montagem no local.' : null,
        },
    };
}
