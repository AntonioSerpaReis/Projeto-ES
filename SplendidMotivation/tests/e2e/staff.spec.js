import { expect, test } from '@playwright/test';
import { login, PNG } from './support';

// Staff no armazém, com as reservas do ArmazemDemoSeeder (levantamento e devolução do "Cliente E2E" hoje).
// Mudam o estado da base: para repetir, recria o e2e-app (docker compose --profile e2e up -d --force-recreate e2e-app).
test.describe('Staff no armazém', () => {
    test('regista um levantamento com os itens verificados e o documento', async ({ page }) => {
        await login(page, 'staff', '/ops/levantamentos');

        const row = page.getByRole('row', { name: /Cliente E2E/ }).filter({ hasText: 'Por levantar' });
        await row.getByRole('link', { name: 'Registar levantamento' }).click();
        await expect(page.getByRole('heading', { name: 'Registar levantamento' })).toBeVisible();

        const confirm = page.getByRole('button', { name: 'Confirmar levantamento' });
        await expect(confirm).toBeDisabled();
        for (const box of await page.getByRole('checkbox', { name: 'Verificado, em bom estado' }).all()) {
            await box.check();
        }
        await page.getByLabel('Nº do documento').fill('12345678 9 ZZ1');
        await page.getByLabel('NIF do cliente').fill('123456789'); // NIF do Cliente E2E (E2eSeeder)
        await confirm.click();

        await expect(page.getByRole('status')).toContainText('Levantamento registado');
    });

    test('regista uma devolução com avaria, fotografia e retenção da caução', async ({ page }) => {
        await login(page, 'staff', '/ops/devolucoes');

        await page
            .getByRole('region', { name: 'Devoluções de hoje' })
            .getByRole('row', { name: /Cliente E2E/ })
            .getByRole('link', { name: 'Registar devolução' })
            .click();
        await expect(page.getByRole('heading', { name: 'Registar devolução' })).toBeVisible();

        const item = page.getByRole('listitem').filter({ has: page.getByRole('group', { name: /^Estado de / }) }).first();
        await item.getByRole('radio', { name: 'Com avaria' }).check();
        await item.getByLabel('Gravidade').selectOption({ label: 'Baixa' });
        await item.getByLabel('Descrição').fill('Fader do canal 3 partido.');
        await item.locator('input[type="file"]').setInputFiles({ name: 'avaria.png', mimeType: 'image/png', buffer: PNG });

        await page.getByRole('radio', { name: /Reter caução/ }).check();
        await page.getByLabel('Valor dos danos').fill('20');
        await page.getByRole('button', { name: 'Confirmar devolução' }).click();

        const status = page.getByRole('status');
        await expect(status.getByRole('heading', { name: 'Devolução registada' })).toBeVisible();
        await expect(status).toContainText('1 avaria registada');
    });
});
