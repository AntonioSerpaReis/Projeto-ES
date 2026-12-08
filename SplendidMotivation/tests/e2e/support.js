import { expect } from '@playwright/test';

/**
 * Apoio dos testes E2E. Correm contra o serviço e2e-app (porta 8001, base `splendid_e2e` recriada a
 * cada arranque, ver docker-compose.yml): login de teste e pagamentos/LLM falsos (config/e2e.php).
 */

/** Inicia sessão como cliente, staff ou admin (utilizadores do E2eSeeder) e abre `next`. */
export async function login(page, role, next = '/') {
    await page.goto(`/_e2e/login/${role}?next=${encodeURIComponent(next)}`);
    await expect(page.locator('#app')).not.toBeEmpty();
}

/** Data AAAA-MM-DD daqui a `days` dias (as reservas dos testes usam datas longe, para não colidirem). */
export function inDays(days) {
    const d = new Date();
    d.setDate(d.getDate() + days);

    return d.toISOString().slice(0, 10);
}

/** Recolhe os erros de JavaScript da página (para confirmar no fim que não houve nenhum). */
export function collectErrors(page) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));

    return errors;
}

/** Abre o detalhe do primeiro equipamento do catálogo (visita Inertia) e espera que a página mude. */
export async function openFirstEquipment(page) {
    await page.locator('main article a[href*="/catalogo/"]').first().click();
    await expect(page).toHaveURL(/\/catalogo\/[^/?]+$/);
    await expect(page.getByRole('heading', { name: 'RESERVAR ESTE EQUIPAMENTO' }).or(page.getByRole('heading', { name: 'Disponibilidade' })).first()).toBeVisible();
}

/** PNG de 1×1 px para os uploads de fotografias (ex.: avarias na devolução). */
export const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'base64',
);
