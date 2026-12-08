import { describe, expect, it } from 'vitest';
import { comparison, plural } from './relatorios';

describe('comparison', () => {
    it('sobe, desce ou não tem base', () => {
        expect(comparison({ growth_percentage: 12.4 })).toEqual({ hint: '12,4% vs. período anterior', trend: 'up' });
        expect(comparison({ growth_percentage: -8 })).toEqual({ hint: '8% vs. período anterior', trend: 'down' });
        expect(comparison({ growth_percentage: null })).toEqual({ hint: 'sem dados do período anterior' });
    });

    it('plural', () => {
        expect(plural(1, 'reserva', 'reservas')).toBe('1 reserva');
        expect(plural(12, 'reserva', 'reservas')).toBe('12 reservas');
    });
});
