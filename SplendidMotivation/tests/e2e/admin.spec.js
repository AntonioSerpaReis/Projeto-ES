import { expect, test } from '@playwright/test';
import { collectErrors, login } from './support';

test.describe('Admin', () => {
    test('vê o dashboard e muda o período', async ({ page }) => {
        const errors = collectErrors(page);
        await login(page, 'admin', '/admin');

        await expect(page.getByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Reservas por mês' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Reservas recentes' })).toBeVisible();

        await page.getByRole('combobox', { name: 'Período' }).selectOption({ label: 'Este mês' });
        await expect(page).toHaveURL(/period=/);
        await expect(page.getByText('Atividade do site · Este mês')).toBeVisible();

        expect(errors).toEqual([]);
    });

    test('adiciona um equipamento no inventário e ele aparece no catálogo', async ({ page }) => {
        const name = `Projetor E2E ${Date.now()}`;
        await login(page, 'admin', '/admin/inventario');

        await page.getByRole('button', { name: '+ Adicionar equipamento' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('heading', { name: 'Adicionar equipamento' })).toBeVisible();
        await dialog.getByLabel('Nome do equipamento').fill(name);
        await dialog.getByLabel('Categoria').selectOption({ label: 'Audiovisual' });
        await dialog.getByLabel('Preço por dia (€)').fill('75');
        await dialog.getByLabel('Caução (€)').fill('150');
        await dialog.getByLabel('Quantidade em stock').fill('2');
        await dialog.getByRole('button', { name: 'Guardar equipamento' }).click();

        await expect(page.getByText('Equipamento adicionado ao catálogo.')).toBeVisible();
        await page.getByRole('main').getByRole('searchbox').fill(name);
        await expect(page.getByRole('row', { name: new RegExp(`^${name} Audiovisual €75 2 / 2`) })).toBeVisible();

        await page.goto('/catalogo');
        await page.getByRole('searchbox', { name: 'Pesquisar equipamento' }).fill(name);
        await expect(page.getByRole('link', { name, exact: true })).toBeVisible();
    });

    test('vê a disponibilidade de um equipamento no calendário', async ({ page }) => {
        await login(page, 'admin', '/admin/disponibilidade');

        await expect(page.getByRole('heading', { name: 'Disponibilidade', level: 1 })).toBeVisible();
        await page.getByRole('combobox', { name: 'Equipamento' }).selectOption({ label: 'Kit Microfones Sem Fios (4 un.)' });

        const calendar = page.getByRole('region', { name: 'Calendário de Kit Microfones Sem Fios (4 un.)' });
        await expect(calendar).toBeVisible();
        await expect(page.getByText(/Stock total: \d+ un\./)).toBeVisible();
        // O levantamento de hoje do ArmazemDemoSeeder ocupa unidades deste equipamento.
        await expect(calendar.getByRole('button', { name: /^#\d+ · Cliente .+ · \d+ un\.$/ }).first()).toBeVisible();

        await calendar.getByRole('tab', { name: 'Lista' }).click();
        await expect(calendar.getByRole('tab', { name: 'Lista' })).toHaveAttribute('aria-selected', 'true');
        await expect(calendar.getByText(/Cliente .+ · \d+ un\./).first()).toBeVisible();
    });
});
