import { describe, expect, it } from 'vitest';
import { rentalDays, shortDate } from './dates';
import { euro, euroCents } from './money';

describe('money', () => {
    it('formata como no mockup', () => {
        expect(euro(120)).toBe('€120');
        expect(euro(1020)).toBe('€1.020');
        expect(euroCents(1020)).toBe('€1.020,00');
        expect(euroCents(720)).toBe('€720,00');
        expect(euroCents(12450.5)).toBe('€12.450,50');
    });
});

describe('dates', () => {
    it('formata e conta dias', () => {
        expect(shortDate('2026-12-12')).toBe('12 dez 2026');
        expect(rentalDays('2026-12-12', '2026-12-15')).toBe(3);
        expect(rentalDays('2026-12-15', '2026-12-12')).toBe(0);
    });
});
