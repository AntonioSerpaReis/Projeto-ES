import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { login } from './support';

// Acessibilidade automática (axe-core, regras WCAG 2.1 A e AA) nas páginas principais de cada papel.
const pages = [
    { role: null, path: '/', name: 'Página inicial' },
    { role: null, path: '/catalogo', name: 'Catálogo' },
    { role: 'cliente', path: '/carrinho', name: 'Carrinho' },
    { role: 'cliente', path: '/reservas', name: 'Histórico de reservas' },
    { role: 'cliente', path: '/perfil', name: 'Perfil' },
    { role: 'cliente', path: '/notificacoes', name: 'Notificações' },
    { role: 'cliente', path: '/orcamento', name: 'Assistente de orçamento' },
    { role: 'staff', path: '/ops/levantamentos', name: 'Staff · Levantamentos' },
    { role: 'staff', path: '/ops/devolucoes', name: 'Staff · Devoluções' },
    { role: 'admin', path: '/admin', name: 'Admin · Dashboard' },
    { role: 'admin', path: '/admin/inventario', name: 'Admin · Inventário' },
];

/** Uma linha por violação: regra, impacto e os primeiros elementos afetados. */
function describe(violations) {
    return violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
}

for (const { role, path, name } of pages) {
    test(`${name} não tem violações WCAG A/AA`, async ({ page }) => {
        if (role) {
            await login(page, role, path);
        } else {
            await page.goto(path);
        }
        await expect(page.getByRole('main')).toBeVisible();
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

        const results = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            // Números "01 02 03" do "Como funciona": decoração (aria-hidden; a ordem vem do <ol>), com a cor
            // do Figma. A WCAG 1.4.3 não se aplica a texto puramente decorativo.
            .exclude('#como-funciona li > [aria-hidden="true"]')
            .analyze();

        expect(describe(results.violations)).toEqual([]);
    });
}

/** Carrega em Tab até o elemento ter o foco (no máximo `max` vezes) e confirma que o tem. */
async function tabUntil(page, locator, max) {
    for (let i = 0; i < max && !(await locator.evaluate((el) => el === document.activeElement)); i++) {
        await page.keyboard.press('Tab');
    }
    await expect(locator).toBeFocused();
}

// Navegação só com o teclado: saltar para o conteúdo, chegar ao catálogo e abrir um equipamento.
test('o visitante navega no catálogo só com o teclado', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('main')).toBeVisible();

    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Saltar para o conteúdo' });
    await expect(skip).toBeFocused();

    // Em tablet e telemóvel os links estão no menu: abre-se com o teclado (Tab até ao botão e Enter).
    const menu = page.getByRole('button', { name: 'Abrir menu' });
    if (await menu.isVisible()) {
        await tabUntil(page, menu, 10);
        await page.keyboard.press('Enter');
    }

    // Tab até ao link "Catálogo" da navegação principal e Enter.
    const catalog = page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Catálogo' }).filter({ visible: true });
    await tabUntil(page, catalog, 10);
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/catalogo$/);

    // A pesquisa recebe o foco pelo teclado e o primeiro equipamento abre com Enter.
    const search = page.getByRole('searchbox', { name: 'Pesquisar equipamento' });
    await tabUntil(page, search, 15);

    const first = page.locator('main article a[href*="/catalogo/"]').first();
    await first.focus();
    await expect(first).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/catalogo\/[^/?]+$/);
    await expect(page.getByRole('heading', { name: 'RESERVAR ESTE EQUIPAMENTO' })).toBeVisible();

    // As datas escolhem-se no calendário também pelo teclado: Tab até um dia livre e Enter.
    await page.getByRole('button', { name: 'Mês seguinte' }).focus();
    const freeDay = page.locator('[data-date] button[tabindex="0"]').filter({ visible: true }).nth(3);
    await tabUntil(page, freeDay, 15);
    await page.keyboard.press('Enter');
    await expect(page.getByText(/escolhe o dia de fim/)).toBeVisible();
});
