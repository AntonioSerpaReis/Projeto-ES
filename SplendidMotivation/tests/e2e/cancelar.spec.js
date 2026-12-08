import { expect, test } from '@playwright/test';
import { inDays, login, reserveAndPay } from './support';

// Cancelar reserva (ecrã 17): modal no Histórico, motivo e confirmação; a reserva passa a "Cancelada".
test('o cliente cancela uma reserva confirmada no histórico', async ({ page }) => {
    await login(page, 'cliente-cancelar', '/reservas');
    const id = await reserveAndPay(page, { start: inDays(60), end: inDays(62) });

    await page.goto('/reservas');
    const card = page.getByRole('listitem').filter({ has: page.locator(`a[href$="/reservas/${id}/fatura"]`) });
    await expect(card.getByText('Confirmada')).toBeVisible();
    await card.getByRole('button', { name: 'Cancelar reserva' }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('heading', { name: /^Cancelar reserva/ })).toBeVisible();
    await dialog.getByLabel('Comentário (opcional)').fill('Evento adiado.');
    await dialog.getByRole('button', { name: 'Confirmar cancelamento' }).click();

    await expect(dialog).toBeHidden();
    await expect(card.getByText('Cancelada')).toBeVisible();
    await expect(card.getByRole('button', { name: 'Cancelar reserva' })).toHaveCount(0);
});
