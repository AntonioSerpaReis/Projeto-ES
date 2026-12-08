import { expect, test } from '@playwright/test';
import { login } from './support';

// Assistente de Orçamento (IA) com o LLM falso do modo E2E (E2eLlmClient): pesquisa o catálogo e propõe
// 1 unidade do primeiro equipamento. O servidor valida a proposta (stock, preços) como com a Gemini.
test('o cliente pede um orçamento ao assistente e adiciona o pacote ao carrinho', async ({ page }) => {
    await login(page, 'cliente-ia', '/orcamento');

    await page.getByRole('textbox', { name: 'Mensagem para o assistente' }).fill('Preciso de som para uma conferência de 80 pessoas.');
    await page.getByRole('button', { name: 'Enviar mensagem' }).click();

    const conversation = page.getByRole('region', { name: 'Conversa com o assistente' });
    await expect(conversation.getByText('Aqui está a minha proposta para o teu evento.')).toBeVisible();

    const suggestion = page.getByRole('complementary', { name: 'Orçamento sugerido' });
    await expect(suggestion.getByText('Teste E2E')).toBeVisible();
    await expect(suggestion.getByText('Total estimado')).toBeVisible();
    await suggestion.getByRole('button', { name: 'Adicionar ao carrinho' }).click();
    await expect(page.getByText('Pacote adicionado ao carrinho.')).toBeVisible();
    await expect(page.getByRole('link', { name: /^Carrinho \(\d+\)$/ })).toBeVisible();

    await page.goto('/carrinho');
    await expect(page.getByRole('link', { name: 'Finalizar compra' }).first()).toBeVisible();
});
