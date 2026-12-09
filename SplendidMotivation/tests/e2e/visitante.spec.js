import { expect, test } from '@playwright/test';
import { collectErrors, openFirstEquipment } from './support';

test('o health check da app responde', async ({ page }) => {
    const response = await page.goto('/up');

    expect(response.ok()).toBeTruthy();
});

// Página inicial: monta o React (Inertia) e mostra a fotografia principal, sem erros de JavaScript.
test('a página inicial carrega sem erros de JavaScript', async ({ page }) => {
    const errors = collectErrors(page);

    const response = await page.goto('/');

    expect(response?.ok()).toBeTruthy();
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.getByRole('img', { name: /palco iluminado num festival/ })).toBeVisible();
    expect(errors).toEqual([]);
});

// Visitante sem sessão: catálogo, filtros, detalhe com o calendário e "Entrar para reservar".
test('o visitante explora o catálogo e vê o detalhe com a disponibilidade', async ({ page }) => {
    const errors = collectErrors(page);

    await page.goto('/catalogo');
    const cards = page.locator('main a[href*="/catalogo/"]');
    await expect(cards.first()).toBeVisible();

    await openFirstEquipment(page);
    await expect(page.getByText('Datas do aluguer')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Mês seguinte' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Entrar para reservar' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Adicionar ao carrinho' })).toHaveCount(0);

    expect(errors).toEqual([]);
});
