import { describe, expect, it } from 'vitest';
import { damageProofProblem, devolutionLines, settlement, toFormData } from './devolucao';

describe('settlement', () => {
    it('sem atraso nem danos devolve a caução toda', () => {
        expect(settlement({ deposit: 150, lateFee: 36, applyLateFee: false, retain: false, damageFee: 0 })).toEqual({
            late: 0, damage: 0, due: 0, retained: 0, refund: 150, excess: 0,
        });
    });

    it('taxa de atraso e danos abaixo da caução: retém só esse valor', () => {
        expect(settlement({ deposit: 150, lateFee: 36, applyLateFee: true, retain: true, damageFee: 40 })).toEqual({
            late: 36, damage: 40, due: 76, retained: 76, refund: 74, excess: 0,
        });
    });

    it('acima da caução: retém tudo e o excedente fica a cobrar', () => {
        expect(settlement({ deposit: 100, lateFee: 0, applyLateFee: true, retain: true, damageFee: '150' })).toMatchObject({
            retained: 100, refund: 0, excess: 50,
        });
    });

    it('ignora valores negativos ou vazios', () => {
        expect(settlement({ deposit: 100, lateFee: -5, applyLateFee: true, retain: true, damageFee: '' }).due).toBe(0);
    });
});

describe('devolutionLines', () => {
    const items = [
        { key: 'a', equipment_id: 1, quantity: 1 },
        { key: 'b', equipment_id: 2, quantity: 4 },
    ];

    it('divide um item com avaria em parte das unidades', () => {
        const lines = devolutionLines(items, {
            b: { damaged: true, units: 1, type: 'Não liga', severity: 'high', notes: ' sem som ', maintenance: true, photos: [] },
        });

        expect(lines).toEqual([
            { equipment_id: 1, quantity: 1, condition_status: 'good' },
            { equipment_id: 2, quantity: 3, condition_status: 'good' },
            {
                equipment_id: 2, quantity: 1, condition_status: 'damaged', damage_type: 'Não liga', severity: 'high',
                damage_notes: 'sem som', send_to_maintenance: true, damage_photos: [],
            },
        ]);
    });

    it('limita as unidades avariadas à quantidade reservada', () => {
        const lines = devolutionLines(items, { a: { damaged: true, units: 5, type: 'Outro', severity: 'low' } });
        expect(lines[0]).toMatchObject({ equipment_id: 1, quantity: 1, condition_status: 'damaged' });
    });
});

describe('toFormData', () => {
    it('usa a notação do Laravel para arrays, booleanos e ficheiros', () => {
        const photo = new File(['x'], 'mic.jpg', { type: 'image/jpeg' });
        const form = toFormData({
            items: [{ equipment_id: 2, send_to_maintenance: true, damage_notes: null, damage_photos: [photo] }],
            late_fee: 36,
        });

        expect(form.get('items[0][equipment_id]')).toBe('2');
        expect(form.get('items[0][send_to_maintenance]')).toBe('1');
        expect(form.has('items[0][damage_notes]')).toBe(false);
        expect(form.get('items[0][damage_photos][0]')).toBeInstanceOf(File);
        expect(form.get('late_fee')).toBe('36');
    });
});

describe('damageProofProblem', () => {
    const items = [{ key: 'a' }, { key: 'b' }];
    const photo = new Blob(['x'], { type: 'image/jpeg' });

    it('sem danos cobrados não exige nada', () => {
        expect(damageProofProblem(items, { a: { damaged: false }, b: { damaged: false } }, 0)).toBeNull();
    });

    it('danos cobrados exigem um item com avaria, com descrição e fotografia', () => {
        expect(damageProofProblem(items, { a: { damaged: false }, b: { damaged: false } }, 40)).toBe('Para cobrar danos, marca o item com avaria.');
        expect(damageProofProblem(items, { a: { damaged: true, notes: 'Partido', photos: [] }, b: { damaged: false } }, 40)).toMatch(/fotografia/);
        expect(damageProofProblem(items, { a: { damaged: true, notes: ' ', photos: [photo] }, b: { damaged: false } }, 40)).toMatch(/descrição/);
        expect(damageProofProblem(items, { a: { damaged: true, notes: 'Partido', photos: [photo] }, b: { damaged: false } }, 40)).toBeNull();
    });
});
