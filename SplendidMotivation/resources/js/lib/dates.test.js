import { describe, expect, it } from 'vitest';
import { monthLong, monthShort } from './dates';

describe('meses dos relatórios', () => {
    it('formata AAAA-MM', () => {
        expect(monthShort('2026-04')).toBe('Abr');
        expect(monthShort('2026-12')).toBe('Dez');
        expect(monthLong('2026-11')).toBe('Novembro 2026');
    });
});
