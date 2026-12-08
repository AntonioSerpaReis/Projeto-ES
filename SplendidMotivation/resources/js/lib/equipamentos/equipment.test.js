import { describe, expect, it } from 'vitest';
import { includedItems, isAvailable, paragraphs, specRows, summary, weightLabel } from './equipment';

const specs = {
    Tipo: 'Ativa',
    Vias: '2 vias',
    Conectividade: 'Bluetooth',
    'Potência (RMS)': '2000 W',
    Incluído: ['Cabo XLR (5 m)', 'Tripé'],
};

describe('equipment helpers', () => {
    it('separa especificações simples das listas de incluídos', () => {
        expect(specRows(specs)).toHaveLength(4);
        expect(specRows(specs)[0]).toEqual({ label: 'Tipo', value: 'Ativa' });
        expect(includedItems(specs)).toEqual(['Cabo XLR (5 m)', 'Tripé']);
        expect(specRows(null)).toEqual([]);
        expect(includedItems(undefined)).toEqual([]);
    });

    it('resume o cartão com até 3 especificações ou as dimensões', () => {
        expect(summary({ specs })).toBe('Ativa · 2 vias · Bluetooth');
        expect(summary({ specs: null, dimensions: '380 × 620 mm' })).toBe('380 × 620 mm');
        expect(summary({ specs: {} })).toBe('');
    });

    it('usa available_quantity quando há período e o stock total sem datas', () => {
        expect(isAvailable({ stock_total: 2 })).toBe(true);
        expect(isAvailable({ stock_total: 0 })).toBe(false);
        expect(isAvailable({ stock_total: 2, available_quantity: 0 })).toBe(false);
        expect(isAvailable({ stock_total: 2, available_quantity: 1, is_active: false })).toBe(false);
    });

    it('divide a descrição em parágrafos e formata o peso', () => {
        expect(paragraphs('Um.\n\nDois.\n \nTrês.')).toEqual(['Um.', 'Dois.', 'Três.']);
        expect(paragraphs(null)).toEqual([]);
        expect(weightLabel(28.5)).toBe('28,5 kg');
        expect(weightLabel(null)).toBeNull();
    });
});
