import { rentalDays } from '@/lib/dates';

/**
 * Lógica da conversa com o Assistente de Orçamento (orcamentoiaopenapi_1.yaml).
 * O assistente não guarda conversas: o browser envia o histórico em cada mensagem.
 */
export const MAX_HISTORY = 20;

/** Histórico no formato do contrato (só role e content), com as últimas 20 mensagens. */
export function historyFor(messages) {
    return messages
        .filter((m) => (m.role === 'user' || m.role === 'assistant') && m.content)
        .slice(-MAX_HISTORY)
        .map(({ role, content }) => ({ role, content }));
}

/** Total de unidades do pacote ("Equipamentos (10 unidades)"). */
export function packageUnits(pkg) {
    return (pkg?.items ?? []).reduce((sum, item) => sum + item.quantity, 0);
}

/** Dias cobrados (incluindo o primeiro e o último, no mínimo 1), como no servidor. */
export function packageDays(pkg) {
    if (!pkg) return 0;

    return Math.max(1, rentalDays(pkg.start_date, pkg.end_date));
}

/** Soma dos preços diários × quantidade ("€1.265 + IVA" por dia). */
export function perDayTotal(pkg) {
    return (pkg?.items ?? []).reduce((sum, item) => sum + item.daily_rate * item.quantity, 0);
}

/** Corpo do POST /assistente-ia/adicionar-carrinho. */
export function cartPayload(pkg) {
    return {
        package_items: pkg.items.map((item) => ({
            equipment_id: item.equipment_id,
            quantity: item.quantity,
            start_date: pkg.start_date,
            end_date: pkg.end_date,
        })),
    };
}

/** Orçamento do campo de texto ("1.500,50" ou "1500") → número, ou null se vazio/inválido. */
export function parseBudget(value) {
    const clean = String(value ?? '')
        .trim()
        .replace(/[€\s]/g, '')
        .replace(/\.(?=\d{3}(\D|$))/g, '')
        .replace(',', '.');
    const number = Number(clean);

    return clean !== '' && Number.isFinite(number) && number >= 1 ? number : null;
}
