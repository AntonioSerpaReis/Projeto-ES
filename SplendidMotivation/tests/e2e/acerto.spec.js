import { expect, test } from '@playwright/test';
import { login } from './support';

// Acerto justo da caução, de ponta a ponta: o Staff regista a devolução em atraso do "Cliente Acerto E2E"
// (ArmazemDemoSeeder) com taxa de atraso → o cliente vê a proposta e contesta → o Admin decide (baixa a
// taxa) e o acerto fica concluído. Os passos dependem uns dos outros e mudam a base: sem repetições.
test.describe('Acerto da caução', () => {
    test.describe.configure({ mode: 'serial', retries: 0 });

    test('o Staff regista a devolução em atraso com taxa de atraso', async ({ page }) => {
        await login(page, 'staff', '/ops/devolucoes');

        await page
            .getByRole('region', { name: 'Em atraso' })
            .getByRole('row', { name: /Cliente Acerto E2E/ })
            .getByRole('link', { name: 'Registar devolução' })
            .click();
        await expect(page.getByRole('heading', { name: 'Registar devolução' })).toBeVisible();

        await page.getByRole('checkbox', { name: 'Aplicar taxa de atraso' }).check();
        await expect(page.getByRole('spinbutton', { name: /Valor da taxa de atraso/ })).not.toHaveValue('0');
        await page.getByRole('button', { name: 'Confirmar devolução' }).click();

        await expect(page.getByRole('heading', { name: 'Devolução registada' })).toBeVisible();
    });

    test('o cliente vê a proposta e contesta', async ({ page }) => {
        await login(page, 'cliente-acerto', '/reservas');

        await page.getByRole('link', { name: /Ver acerto da caução|Pagar valor em dívida/ }).first().click();
        await expect(page.getByRole('heading', { name: 'Acerto da caução' })).toBeVisible();
        await expect(page.getByText('Pode contestar')).toBeVisible();

        const contest = page.getByRole('button', { name: 'Contestar acerto' });
        await expect(contest).toBeDisabled();
        await page.getByLabel('Motivo').fill('Avisei a equipa do atraso e combinámos a devolução para hoje.');
        await contest.click();

        await expect(page.getByRole('status')).toContainText('Contestaste este acerto');
    });

    test('o Admin decide o acerto contestado e baixa a taxa', async ({ page }) => {
        await login(page, 'admin', '/admin/acertos');

        await page.getByRole('row', { name: /Cliente Acerto E2E/ }).getByRole('button', { name: 'Decidir' }).click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel(/Taxa de atraso \(máx\./).fill('10');
        await dialog.getByLabel('Nota para o cliente (opcional)').fill('Taxa reduzida: o atraso foi combinado.');
        await dialog.getByRole('button', { name: 'Decidir' }).click();

        await expect(page.getByRole('row', { name: /Cliente Acerto E2E/ })).toContainText('Concluído');
    });

    test('o cliente vê o acerto concluído', async ({ page }) => {
        await login(page, 'cliente-acerto', '/reservas');

        await page.getByRole('link', { name: /Ver acerto da caução|Pagar valor em dívida/ }).first().click();
        await expect(page.getByRole('status')).toContainText('O acerto está concluído');
    });
});
