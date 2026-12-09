/**
 * Registo da devolução (ecrã 27): contas da caução mostradas ao Staff e o pedido multipart para
 * POST /api/v1/reservas/{id}/devolucao. O servidor volta a calcular tudo; isto é só a pré-visualização.
 */
const round = (n) => Math.round(n * 100) / 100;
const positive = (n) => Math.max(0, Number(n) || 0);

/**
 * Taxa de atraso + danos a cobrar, o que fica retido da caução, o que volta ao cliente e o excedente
 * (fica em dívida: nunca se cobra o cartão guardado).
 */
export function settlement({ deposit, lateFee, applyLateFee, retain, damageFee }) {
    const late = applyLateFee ? round(positive(lateFee)) : 0;
    const damage = retain ? round(positive(damageFee)) : 0;
    const due = round(late + damage);
    const held = round(positive(deposit));
    const retained = Math.min(due, held);

    return { late, damage, due, retained, refund: round(held - retained), excess: round(due - retained) };
}

/**
 * Linhas `items` do pedido: um item com avaria em parte das unidades divide-se numa linha em bom estado
 * e numa linha avariada (com tipo, gravidade, descrição, fotografias e envio para manutenção).
 */
export function devolutionLines(items, states) {
    return items.flatMap((item) => {
        const s = states[item.key] ?? {};
        if (!s.damaged) {
            return [{ equipment_id: item.equipment_id, quantity: item.quantity, condition_status: 'good' }];
        }

        const units = Math.min(item.quantity, Math.max(1, Number(s.units) || 1));
        const damaged = {
            equipment_id: item.equipment_id,
            quantity: units,
            condition_status: 'damaged',
            damage_type: s.type,
            severity: s.severity,
            damage_notes: s.notes?.trim() || null,
            send_to_maintenance: Boolean(s.maintenance),
            damage_photos: s.photos ?? [],
        };

        return units < item.quantity
            ? [{ equipment_id: item.equipment_id, quantity: item.quantity - units, condition_status: 'good' }, damaged]
            : [damaged];
    });
}

/** Objeto (com arrays e ficheiros) → FormData no formato do Laravel: items[0][damage_photos][0]. */
export function toFormData(data, form = new FormData(), prefix = '') {
    Object.entries(data).forEach(([key, value]) => {
        const name = prefix ? `${prefix}[${key}]` : key;
        if (value === null || value === undefined) return;
        if (value instanceof Blob) {
            form.append(name, value);
        } else if (Array.isArray(value) || typeof value === 'object') {
            toFormData(value, form, name);
        } else if (typeof value === 'boolean') {
            form.append(name, value ? '1' : '0');
        } else {
            form.append(name, String(value));
        }
    });

    return form;
}

/**
 * Danos cobrados têm de ficar comprovados (o cliente vê-os antes de a caução ser capturada): devolve a
 * mensagem do que falta, ou null. O servidor valida o mesmo.
 */
export function damageProofProblem(items, states, damageFee) {
    if (positive(damageFee) <= 0) return null;

    const damaged = items.filter((item) => states[item.key]?.damaged);
    if (damaged.length === 0) return 'Para cobrar danos, marca o item com avaria.';

    const missing = damaged.some((item) => !states[item.key].notes?.trim() || (states[item.key].photos ?? []).length === 0);

    return missing ? 'Cada avaria cobrada precisa de uma descrição e de pelo menos uma fotografia.' : null;
}
