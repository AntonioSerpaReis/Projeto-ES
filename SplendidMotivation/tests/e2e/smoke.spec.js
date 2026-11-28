import { expect, test } from '@playwright/test';

// Fase 0: confirma que a app responde e que a página inicial monta o React (Inertia + Vite).
// Usa o browser (page) e não o fixture "request": no contentor, só o browser
// encaminha "localhost" para o host (ver playwright.config.js).
test('o health check da app responde', async ({ page }) => {
    const response = await page.goto('/up');

    expect(response.ok()).toBeTruthy();
});

test('a página inicial carrega sem erros de JavaScript', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));

    const response = await page.goto('/');

    expect(response?.ok()).toBeTruthy();
    await expect(page.locator('#app')).not.toBeEmpty();
    expect(errors).toEqual([]);
});
