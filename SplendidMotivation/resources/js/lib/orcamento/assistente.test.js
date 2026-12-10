import { describe, expect, it } from 'vitest';
import { cartPayload, historyFor, packageDays, packageUnits, parseBudget, perDayTotal } from './assistente';

const pkg = {
    start_date: '2026-12-12',
    end_date: '2026-12-12',
    items: [
        { equipment_id: 1, equipment_name: 'Coluna Line Array 2000W', quantity: 4, daily_rate: 120 },
        { equipment_id: 2, equipment_name: 'Mesa de Mistura Digital', quantity: 1, daily_rate: 95 },
    ],
};

describe('assistente', () => {
    it('envia só role e content das últimas 20 mensagens', () => {
        const messages = Array.from({ length: 25 }, (_, i) => ({ role: i % 2 ? 'assistant' : 'user', content: `m${i}`, package: {} }));
        const history = historyFor([...messages, { role: 'error', content: 'falhou' }]);

        expect(history).toHaveLength(20);
        expect(history[0]).toEqual({ role: 'assistant', content: 'm5' });
        expect(history.at(-1)).toEqual({ role: 'user', content: 'm24' });
    });

    it('conta unidades, dias e o total por dia do pacote', () => {
        expect(packageUnits(pkg)).toBe(5);
        expect(packageDays(pkg)).toBe(1); // um só dia conta 1
        expect(packageDays({ ...pkg, end_date: '2026-12-15' })).toBe(4); // 12, 13, 14 e 15
        expect(perDayTotal(pkg)).toBe(575);
        expect(packageUnits(null)).toBe(0);
    });

    it('monta o pedido para adicionar ao carrinho', () => {
        expect(cartPayload(pkg)).toEqual({
            package_items: [
                { equipment_id: 1, quantity: 4, start_date: '2026-12-12', end_date: '2026-12-12' },
                { equipment_id: 2, quantity: 1, start_date: '2026-12-12', end_date: '2026-12-12' },
            ],
        });
    });

    it('lê o orçamento escrito em formato português', () => {
        expect(parseBudget('1500')).toBe(1500);
        expect(parseBudget('1.500,50 €')).toBe(1500.5);
        expect(parseBudget(' 800,00')).toBe(800);
        expect(parseBudget('')).toBeNull();
        expect(parseBudget('abc')).toBeNull();
        expect(parseBudget('0')).toBeNull();
    });
});
