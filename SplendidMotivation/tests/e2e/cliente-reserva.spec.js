import { expect, test } from '@playwright/test';
import { inDays, login, openFirstEquipment, pickDates } from './support';

// Fluxo principal do cliente: detalhe → carrinho → checkout (levantamento) → pagamento por MB WAY
// (gateway falso do modo E2E) → pedido confirmado → histórico → fatura.
test('o cliente reserva, paga e encontra a reserva no histórico', async ({ page }) => {
    test.setTimeout(90_000);
    await login(page, 'cliente', '/catalogo');

    await openFirstEquipment(page);
    const start = inDays(40);
    const end = inDays(42);
    await pickDates(page, start, end);
    await expect(page.getByText(/· 3 dias$/)).toBeVisible();
    await expect(page.getByText(/Disponível nestas datas/)).toBeVisible();
    await page.getByRole('button', { name: 'Adicionar ao carrinho' }).click();
    await expect(page.getByText('Equipamento adicionado ao carrinho', { exact: false })).toBeVisible();

    await page.goto('/carrinho');
    await page.getByRole('link', { name: 'Finalizar compra' }).first().click();

    await expect(page).toHaveURL(/\/checkout/);
    await page.getByRole('radio', { name: /Levantar na sede/ }).check();
    await page.getByLabel('Data de levantamento').fill(start);
    await page.getByLabel('Hora de levantamento').fill('10:00');
    await page.getByRole('checkbox', { name: /aceito os termos/ }).check();
    await page.getByRole('checkbox', { name: /Autorizo a retenção da caução/ }).check();
    await page.getByRole('button', { name: 'Continuar para pagamento' }).click();

    await expect(page).toHaveURL(/\/checkout\/pagamento/);
    await page.getByRole('radio', { name: /MB WAY/ }).check();
    await page.getByLabel('Telemóvel MB WAY').fill('+351912345678');
    const pay = page.getByRole('button', { name: /^Pagar/ });
    await expect(pay).toBeDisabled();
    await page.getByRole('checkbox', { name: /Autorizo a cobrança/ }).check();
    await pay.click();

    await expect(page).toHaveURL(/\/checkout\/confirmado/, { timeout: 20_000 });
    await expect(page.getByRole('heading', { name: 'Reserva confirmada' })).toBeVisible({ timeout: 20_000 });

    await page.goto('/reservas');
    await expect(page.getByText('Confirmada').first()).toBeVisible();
    await page.getByRole('link', { name: 'Descarregar fatura' }).first().click();
    await expect(page.getByRole('heading', { name: /^Fatura/ })).toBeVisible();
});
