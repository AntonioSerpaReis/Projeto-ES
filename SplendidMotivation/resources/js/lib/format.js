/**
 * Helpers de formatação partilhados pelos formulários.
 */

/** NIF português: só algarismos, no máximo 9 (ignora espaços, pontos, "PT", etc.). */
export function sanitizeNif(value) {
    return String(value ?? '')
        .replace(/\D+/g, '')
        .slice(0, 9);
}

/**
 * NIF português válido: 9 algarismos e dígito de controlo certo (módulo 11),
 * a mesma regra do servidor (app/Rules/Nif.php).
 */
export function isValidNif(value) {
    const nif = String(value ?? '');
    if (!/^\d{9}$/.test(nif)) {
        return false;
    }

    let sum = 0;
    for (let i = 0; i < 8; i++) {
        sum += Number(nif[i]) * (9 - i);
    }

    const check = 11 - (sum % 11);

    return (check >= 10 ? 0 : check) === Number(nif[8]);
}

export const NIF_INVALIDO = 'O NIF não é válido. Confirma os algarismos.';

/** Erro do NIF a mostrar enquanto se escreve: só quando já tem os 9 algarismos. */
export function nifLiveError(value) {
    return String(value ?? '').length === 9 && !isValidNif(value) ? NIF_INVALIDO : null;
}
