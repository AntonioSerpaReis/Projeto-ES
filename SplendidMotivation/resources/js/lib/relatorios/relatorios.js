/**
 * Ajudantes das páginas de relatórios do Admin.
 */

/** Nota de um cartão com a comparação ao período anterior: { hint, trend } para o StatCard. */
export function comparison({ growth_percentage: growth }) {
    if (growth === null || growth === undefined) return { hint: 'sem dados do período anterior' };

    return {
        hint: `${Math.abs(growth).toLocaleString('pt-PT')}% vs. período anterior`,
        trend: growth < 0 ? 'down' : 'up',
    };
}

/** "1 reserva", "12 reservas" */
export function plural(n, one, many) {
    return `${n.toLocaleString('pt-PT')} ${n === 1 ? one : many}`;
}
