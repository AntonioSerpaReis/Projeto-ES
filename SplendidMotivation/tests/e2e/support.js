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
    await expect(page.getByRole('heading', { name: 'RESERVAR ESTE EQUIPAMENTO' })).toBeVisible();
}

/**
 * Escolhe o período no calendário do Detalhe do Equipamento (1.º clique = início, 2.º = fim),
 * avançando os meses até o dia aparecer.
 */
export async function pickDates(page, start, end) {
    for (const iso of [start, end]) {
        const day = page.locator(`[data-date="${iso}"] button`);
        for (let i = 0; i < 4 && !(await day.isVisible()); i++) {
            await page.getByRole('button', { name: 'Mês seguinte' }).click();
        }
        await day.click();
    }
}

/** PNG de 1×1 px para os uploads de fotografias (ex.: avarias na devolução). */
export const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'base64',
);

/**
 * Cria e paga (MB WAY, gateway falso) uma reserva com levantamento pela API /api/v1, a partir do browser
 * (sessão e XSRF do utilizador autenticado). Para os testes que precisam de uma reserva confirmada mas
 * não testam o checkout. Devolve o id da reserva.
 */
export async function reserveAndPay(page, { start, end, quantity = 1 }) {
    return page.evaluate(
        async ({ start, end, quantity }) => {
            const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
            const call = async (method, url, body) => {
                const response = await fetch(`/api/v1${url}`, {
                    method,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': xsrf,
                    },
                    body: body ? JSON.stringify(body) : undefined,
                });
                const data = await response.json().catch(() => null);
                if (!response.ok) throw new Error(`${method} ${url}: ${response.status} ${JSON.stringify(data)}`);

                return data;
            };

            const { items } = await call('GET', '/catalogo?per_page=1');
            await call('POST', '/carrinho', { equipment_id: items[0].id, quantity, start_date: start, end_date: end });
            const me = await call('GET', '/perfil');
            const { reservation } = await call('POST', '/checkout', {
                contact_details: { name: me.name, email: me.email, phone: me.phone, nif: me.nif },
                delivery_method: 'pickup',
                payment_method: 'mbway',
                terms_accepted: true,
                deposit_authorized: true,
                pickup_datetime: `${start}T11:00:00Z`, // 10:00 nos Açores (inverno)
            });
            await call('POST', '/checkout/pagamento', {
                reservations_id: reservation.id,
                payment_method: 'mbway',
                deposit_terms_accepted: true,
                mbway_phone: me.phone,
            });

            return reservation.id;
        },
        { start, end, quantity },
    );
}
