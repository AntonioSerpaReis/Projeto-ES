import { describe, expect, it } from 'vitest';
import { filterQuery } from './ReportFilters';

describe('filterQuery', () => {
    it('só envia as datas no período personalizado', () => {
        expect(filterQuery({ period: '6_months', from: '2026-11-01', to: '2026-11-30', equipment_id: '' })).toEqual({ period: '6_months' });
        expect(filterQuery({ period: 'custom', from: '2026-11-01', to: '2026-11-30', equipment_id: 7 })).toEqual({
            period: 'custom', from: '2026-11-01', to: '2026-11-30', equipment_id: 7,
        });
    });
});
