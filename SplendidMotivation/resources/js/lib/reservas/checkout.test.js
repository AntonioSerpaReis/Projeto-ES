import { afterEach, describe, expect, it } from 'vitest';
import { checkoutPayload, clearCheckout, deliverySlots, loadCheckout, pickupDateRange, POSTAL_CODE, rentalPeriod, saveCheckout, toUtcIso } from './checkout';

const items = [
    { start_date: '2026-12-14', end_date: '2026-12-16' },
    { start_date: '2026-12-12', end_date: '2026-12-15' },
];

const contact = { name: 'João Silva', email: 'joao@exemplo.pt', phone: '+351912345678', nif: '123456789' };

describe('checkout', () => {
    afterEach(() => clearCheckout());

    it('guarda e lê os dados do checkout no browser', () => {
        expect(loadCheckout()).toBeNull();
        saveCheckout({ contact });
        expect(loadCheckout()).toEqual({ contact });
        clearCheckout();
        expect(loadCheckout()).toBeNull();
    });

    it('valida o código postal português', () => {
        expect(['9500', '9500-000', '9545'].every((c) => POSTAL_CODE.test(c))).toBe(true);
        expect(['', '950', '9500-00', 'abcd', '9500 000'].some((c) => POSTAL_CODE.test(c))).toBe(false);
    });

    it('calcula o período do aluguer (primeiro início, último fim)', () => {
        expect(rentalPeriod(items)).toEqual({ start: '2026-12-12', end: '2026-12-16' });
        expect(rentalPeriod([])).toEqual({ start: null, end: null });
    });

    it('gera janelas de entrega e recolha sem as que já passaram', () => {
        const slots = deliverySlots(items, new Date('2026-12-01T00:00:00'));
        expect(slots.delivery.map((s) => s.label)).toEqual([
            '11 dez 2026 · 09:00–11:00',
            '11 dez 2026 · 11:00–13:00',
            '11 dez 2026 · 14:00–16:00',
            '11 dez 2026 · 16:00–18:00',
            '12 dez 2026 · 09:00–11:00',
            '12 dez 2026 · 11:00–13:00',
        ]);
        expect(slots.collection[0]).toEqual({ value: '2026-12-16T10:00:00', label: '16 dez 2026 · 10:00–12:00' });

        const late = deliverySlots(items, new Date('2026-12-12T10:00:00'));
        expect(late.delivery.map((s) => s.value)).toEqual(['2026-12-12T11:00:00']);

        // Na véspera à tarde ainda há janelas (antes só sobrava uma e a caixa podia ficar vazia).
        const eve = deliverySlots(items, new Date('2026-12-11T15:00:00'));
        expect(eve.delivery.map((s) => s.value)).toEqual(['2026-12-11T16:00:00', '2026-12-12T09:00:00', '2026-12-12T11:00:00']);

        expect(deliverySlots(items, new Date('2026-12-12T12:00:00')).delivery).toEqual([]);
    });

    it('só deixa levantar no dia de início ou até N dias antes', () => {
        const now = new Date('2026-12-01T10:00:00');
        expect(pickupDateRange(items, 2, null, now)).toEqual({ min: '2026-12-10', max: '2026-12-12', value: '2026-12-12' });

        // A data guardada só se mantém se ainda estiver dentro do intervalo.
        expect(pickupDateRange(items, 2, '2026-12-11', now).value).toBe('2026-12-11');
        expect(pickupDateRange(items, 2, '2026-12-05', now).value).toBe('2026-12-12');

        // Dias que já passaram não contam.
        expect(pickupDateRange(items, 2, null, new Date('2026-12-11T09:00:00')).min).toBe('2026-12-11');
        expect(pickupDateRange([], 2)).toEqual({ min: null, max: null, value: null });
    });

    it('monta o pedido de levantamento do contrato', () => {
        const payload = checkoutPayload(
            { contact, delivery_method: 'pickup', pickup: { date: '2026-12-12', time: '10:00' } },
            'credit_card',
        );

        expect(payload).toEqual({
            contact_details: contact,
            delivery_method: 'pickup',
            payment_method: 'credit_card',
            terms_accepted: true,
            deposit_authorized: true,
            pickup_datetime: toUtcIso('2026-12-12T10:00:00'),
        });
    });

    it('monta o pedido de entrega com a hora da recolha e a montagem nas notas', () => {
        const payload = checkoutPayload(
            {
                contact,
                delivery_method: 'delivery',
                delivery: {
                    address: 'Parque Urbano de Ponta Delgada',
                    postal_code: '9500-000',
                    city: 'Ponta Delgada',
                    latitude: 37.7412,
                    longitude: -25.6756,
                    scheduled_at: '2026-12-12T09:00:00',
                    collection_scheduled_at: '2026-12-15T10:00:00',
                    assembly: true,
                },
            },
            'mbway',
        );

        expect(payload.pickup_datetime).toBeUndefined();
        expect(payload.payment_method).toBe('mbway');
        expect(payload.delivery).toMatchObject({
            address: 'Parque Urbano de Ponta Delgada',
            latitude: 37.7412,
            scheduled_at: toUtcIso('2026-12-12T09:00:00'),
            collection_scheduled_at: toUtcIso('2026-12-15T10:00:00'),
            notes: 'Pedido de montagem no local.',
        });
    });
});
