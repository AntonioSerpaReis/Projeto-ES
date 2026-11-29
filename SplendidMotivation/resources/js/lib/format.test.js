import { describe, expect, it } from 'vitest';
import { isValidNif, nifLiveError, NIF_INVALIDO, sanitizeNif } from './format';

describe('sanitizeNif', () => {
    it('fica só com algarismos e no máximo 9', () => {
        expect(sanitizeNif('123 456 789')).toBe('123456789');
        expect(sanitizeNif('PT123.456.789')).toBe('123456789');
        expect(sanitizeNif('PT 123 456 789')).toBe('123456789');
        expect(sanitizeNif('123 456 789')).toBe('123456789');
        expect(sanitizeNif('1234567890123')).toBe('123456789');
        expect(sanitizeNif('abc')).toBe('');
        expect(sanitizeNif(null)).toBe('');
    });
});

describe('isValidNif', () => {
    it('aceita NIFs com o dígito de controlo certo (iguais ao servidor)', () => {
        for (const nif of ['123456789', '999999990', '500100144', '504615947', '501442600']) {
            expect(isValidNif(nif)).toBe(true);
        }
    });

    it('recusa dígito de controlo errado ou formato errado', () => {
        for (const nif of ['123456780', '111111111', '12345678', '12345678a', '', null]) {
            expect(isValidNif(nif)).toBe(false);
        }
    });
});

describe('nifLiveError', () => {
    it('só avisa quando os 9 algarismos estão escritos', () => {
        expect(nifLiveError('1234')).toBeNull();
        expect(nifLiveError('123456789')).toBeNull();
        expect(nifLiveError('123456780')).toBe(NIF_INVALIDO);
    });
});
