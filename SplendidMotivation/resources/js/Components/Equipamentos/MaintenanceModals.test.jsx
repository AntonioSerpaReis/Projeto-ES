import { describe, expect, it } from 'vitest';
import { localIso, maintenancePayload } from './MaintenanceModals';

describe('maintenancePayload', () => {
    it('monta o corpo de POST /manutencoes com entrada às 09:00 e previsão às 18:00', () => {
        const payload = maintenancePayload({
            equipment_id: '3', quantity: '2', type: 'preventive', status: 'scheduled',
            start: '2026-12-20', due: '2026-12-21', description: '  Revisão semestral ',
        });

        expect(payload).toEqual({
            equipment_id: 3, quantity: 2, type: 'preventive', status: 'scheduled', description: 'Revisão semestral',
            started_at: new Date('2026-12-20T09:00').toISOString(),
            expected_end_at: new Date('2026-12-21T18:00').toISOString(),
        });
    });

    it('sem previsão envia null e a quantidade mínima é 1', () => {
        const payload = maintenancePayload({ equipment_id: 1, quantity: '', type: 'corrective', status: 'in_progress', start: '2026-12-20', due: '', description: 'x' });

        expect(payload.expected_end_at).toBeNull();
        expect(payload.quantity).toBe(1);
        expect(localIso('', '09:00')).toBeNull();
    });
});
