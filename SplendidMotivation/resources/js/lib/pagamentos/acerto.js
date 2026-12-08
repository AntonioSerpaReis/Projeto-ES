/**
 * Acerto da caução (DepositSettlement de pagamentosopenapi_1.yaml): textos para o cliente e o Admin.
 */
export const settlementStatusLabels = {
    review: 'Em revisão',
    proposed: 'Pode contestar',
    disputed: 'Contestado',
    settled: 'Concluído',
};

export const severityLabels = { low: 'Baixa', medium: 'Média', high: 'Alta' };

const months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** "9 dez, 14:30" no fuso dos Açores (as datas vêm em UTC). Meses à mão: nem todos os Node têm o pt-PT. */
export function dateTimeLabel(iso) {
    if (!iso) return null;

    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Atlantic/Azores',
        day: 'numeric',
        month: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(iso));
    const get = (type) => parts.find((p) => p.type === type)?.value ?? '';

    return `${Number(get('day'))} ${months[Number(get('month')) - 1]}, ${get('hour')}:${get('minute')}`;
}

/** Há valor em dívida por pagar (depois de o acerto fechar). */
export function hasDebt(s) {
    return s.status === 'settled' && s.outstanding > 0 && !s.outstanding_paid;
}
