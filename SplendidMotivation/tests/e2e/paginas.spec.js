import { expect, test } from '@playwright/test';
import { collectErrors, login } from './support';

/**
 * Percorre todas as páginas de cada papel (e o primeiro detalhe das listas): cada uma responde sem erro,
 * tem título, não lança erros de JavaScript e não tem scroll horizontal (nos três tamanhos de ecrã).
 * Só lê: não muda dados, por isso pode correr em paralelo com os outros specs.
 */
const pages = {
    visitante: ['/', '/catalogo'],
    cliente: ['/carrinho', '/reservas', '/perfil', '/metodos-pagamento', '/notificacoes', '/orcamento'],
    staff: ['/ops/levantamentos', '/ops/devolucoes', '/ops/entregas', '/ops/recolhas', '/ops/notificacoes'],
    admin: ['/admin', '/admin/inventario', '/admin/disponibilidade', '/admin/manutencao', '/admin/relatorios', '/admin/utilizadores', '/admin/acertos'],
};

// Listas com links para um detalhe: abre-se o primeiro (fatura, levantamento, devolução, entrega...).
const details = {
    '/catalogo': 'main article a[href*="/catalogo/"]',
    '/reservas': 'main a[href$="/fatura"]',
    '/ops/levantamentos': 'main a[href*="/ops/levantamentos/"]',
    '/ops/devolucoes': 'main a[href*="/ops/devolucoes/"]',
    '/ops/entregas': 'main a[href*="/ops/entregas/"]',
};

async function checkPage(page, url) {
    const errors = collectErrors(page);
    const response = await page.goto(url);

    expect(response?.status(), `${url} respondeu ${response?.status()}`).toBeLessThan(400);
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
    // Dá tempo aos pedidos da página (axios) antes de verificar os erros e a largura.
    await page.waitForLoadState('networkidle');

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, `${url} tem ${overflow} px de scroll horizontal`).toBeLessThanOrEqual(1);
    expect(errors, `${url} lançou erros de JavaScript`).toEqual([]);
}

for (const [role, urls] of Object.entries(pages)) {
    test.describe(`Páginas · ${role}`, () => {
        for (const url of urls) {
            test(`${url} abre sem erros`, async ({ page }) => {
                if (role !== 'visitante') await login(page, role);

                await checkPage(page, url);

                if (details[url]) {
                    const link = page.locator(details[url]).first();
                    if (await link.count()) {
                        await checkPage(page, await link.getAttribute('href'));
                    }
                }
            });
        }
    });
}
