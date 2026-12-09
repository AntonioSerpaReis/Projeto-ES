import { describe, expect, it } from 'vitest';
import { dateTimeLabel, hasDebt, settlementStatusLabels } from './acerto';

describe('hasDebt', () => {
    const settled = { status: 'settled', outstanding: 50, outstanding_paid: false };

    it('há dívida quando o acerto fechou com um valor acima da caução por pagar', () => {
        expect(hasDebt(settled)).toBe(true);
    });

    it('não há dívida enquanto o acerto não fecha', () => {
        for (const status of ['review', 'proposed', 'disputed']) {
            expect(hasDebt({ ...settled, status })).toBe(false);
        }
    });

    it('não há dívida quando a caução chegou ou a dívida já foi paga', () => {
        expect(hasDebt({ ...settled, outstanding: 0 })).toBe(false);
        expect(hasDebt({ ...settled, outstanding_paid: true })).toBe(false);
    });
});

describe('dateTimeLabel', () => {
    it('mostra a data em UTC no fuso dos Açores (inverno: UTC−1)', () => {
        expect(dateTimeLabel('2026-12-09T15:30:00Z')).toBe('9 dez, 14:30');
    });

    it('no verão os Açores estão em UTC+0', () => {
        expect(dateTimeLabel('2026-07-15T09:05:00Z')).toBe('15 jul, 09:05');
    });

    it('muda de dia quando a hora UTC é logo a seguir à meia-noite', () => {
        expect(dateTimeLabel('2027-01-01T00:30:00Z')).toBe('31 dez, 23:30');
    });

    it('sem data devolve null', () => {
        expect(dateTimeLabel(null)).toBeNull();
        expect(dateTimeLabel(undefined)).toBeNull();
    });
});

describe('settlementStatusLabels', () => {
    it('tem um texto para cada estado do contrato', () => {
        expect(Object.keys(settlementStatusLabels).sort()).toEqual(['disputed', 'proposed', 'review', 'settled']);
    });
});
