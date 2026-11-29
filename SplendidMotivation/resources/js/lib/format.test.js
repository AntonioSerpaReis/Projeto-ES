import { describe, expect, it } from 'vitest';
import { sanitizeNif } from './format';

describe('sanitizeNif', () => {
    it('fica só com algarismos e no máximo 9', () => {
        expect(sanitizeNif('123 456 789')).toBe('123456789');
        expect(sanitizeNif('PT123.456.789')).toBe('123456789');
        expect(sanitizeNif('123 456 789')).toBe('123456789');
        expect(sanitizeNif('1234567890123')).toBe('123456789');
        expect(sanitizeNif('abc')).toBe('');
        expect(sanitizeNif(null)).toBe('');
    });
});
