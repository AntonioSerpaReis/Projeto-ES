import { describe, expect, it } from 'vitest';
import { periodLabel, rentalDays, shortDate } from './dates';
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
        expect(rentalDays('2026-12-12', '2026-12-15')).toBe(4);
        expect(rentalDays('2026-12-12', '2026-12-12')).toBe(1);
        expect(rentalDays('2026-12-15', '2026-12-12')).toBe(0);
        expect(periodLabel('2026-12-12', '2026-12-15')).toBe('12 – 15 dez 2026');
        expect(periodLabel('2026-11-08', '2026-11-10')).toBe('08 – 10 nov 2026');
        expect(periodLabel('2026-06-05', '2026-06-05')).toBe('05 jun 2026');
        expect(periodLabel('2026-11-28', '2026-12-02')).toBe('28 nov – 02 dez 2026');
    });
});
