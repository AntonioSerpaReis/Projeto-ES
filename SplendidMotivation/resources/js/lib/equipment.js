/**
 * Helpers para mostrar um equipamento da API (schema Equipment de equipamentosopenapi_1.yaml).
 * Nas `specs` (objeto JSON), os valores simples são especificações técnicas e as listas
 * (ex.: "Incluído") são o que vem incluído no aluguer.
 */

/** Especificações técnicas: [{ label, value }] só com os valores simples. */
export function specRows(specs) {
    return Object.entries(specs ?? {})
        .filter(([, value]) => value !== null && typeof value !== 'object')
        .map(([label, value]) => ({ label, value: String(value) }));
}

/** O que vem incluído no aluguer: junta todas as listas das specs. */
export function includedItems(specs) {
    return Object.values(specs ?? {})
        .filter(Array.isArray)
        .flat()
        .map(String);
}

/** Resumo do cartão ("Ativa · 2 vias · Bluetooth"): até 3 especificações, ou as dimensões. */
export function summary(equipment) {
    const values = specRows(equipment.specs).slice(0, 3).map((s) => s.value);

    return values.length > 0 ? values.join(' · ') : (equipment.dimensions ?? '');
}

/** Há unidades livres? Com datas na consulta usa `available_quantity`; sem datas, o stock total. */
export function isAvailable(equipment) {
    const quantity = equipment.available_quantity ?? equipment.stock_total;

    return equipment.is_active !== false && quantity > 0;
}

/** Parágrafos da descrição (separados por linha em branco). */
export function paragraphs(text) {
    return String(text ?? '')
        .split(/\n\s*\n/)
        .map((p) => p.trim())
        .filter(Boolean);
}

/** "28 kg" a partir do peso numérico da API. */
export function weightLabel(weight) {
    if (weight === null || weight === undefined || weight === '') return null;

    return `${String(Number(weight)).replace('.', ',')} kg`;
}
