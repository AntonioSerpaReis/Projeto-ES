/**
 * Helpers de formatação partilhados pelos formulários.
 */

/** NIF português: só algarismos, no máximo 9 (ignora espaços, pontos, "PT", etc.). */
export function sanitizeNif(value) {
    return String(value ?? '')
        .replace(/\D+/g, '')
        .slice(0, 9);
}
