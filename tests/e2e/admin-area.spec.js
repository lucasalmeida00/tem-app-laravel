import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Ids do E2eSeeder: 1 empreendedor, 2 avaliador, 3 dono dos empreendimentos 1 e 2, 4 administradora.
const COMPLETE_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';

async function loginAs(page, userId) {
  await page.goto(`${BASE}/_test_login/${userId}`);
  await page.waitForURL('**/dashboard');
}

test.describe('Área de administração (ticket #8)', () => {

  test('1. Administradora vê o link "Administração" no painel normal e chega à tabela', async ({ page }) => {
    await loginAs(page, 4);

    // O painel continua sendo o de um empreendedor
    await expect(page.locator('.dashboard-section-heading')).toHaveText('Seus Empreendimentos');
    const link = page.locator('#admin-link');
    await expect(link).toBeVisible();
    await expect(link).toHaveText('Administração');
    await page.screenshot({ path: `${SHOTS}/t8-painel-link-administracao.png`, fullPage: true });

    await link.click();
    await page.waitForURL('**/admin');
    await expect(page.locator('h1.tem-title')).toHaveText('Administração');
  });

  test('2. Tabela lista todos os empreendimentos com nome, dono, tipo e completo', async ({ page }) => {
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    const headers = page.locator('#admin-businesses-table thead th');
    await expect(headers).toContainText(['Nome', 'Dono', 'Tipo', 'Completo']);

    for (const name of ['Sabores da Colina', 'Costura Viva Ateliê', 'Oficina Recicla Bairro']) {
      await expect(page.locator('#admin-businesses-table tbody tr', { hasText: name })).toHaveCount(1);
    }

    const complete = page.locator(`tr[data-business-hash="${COMPLETE_HASH}"]`);
    await expect(complete.locator('[data-col="nome"]')).toHaveText('Sabores da Colina');
    await expect(complete.locator('[data-col="dono"]')).toContainText('Bruno Completo (fictício)');
    await expect(complete.locator('[data-col="completo"]')).toHaveText('Sim');
    await expect(complete.locator('[data-col="tipo"]')).not.toBeEmpty();

    const partial = page.locator('#admin-businesses-table tbody tr', { hasText: 'Oficina Recicla Bairro' });
    await expect(partial.locator('[data-col="dono"]')).toContainText('Ana Empreendedora (fictícia)');
    await expect(partial.locator('[data-col="completo"]')).toHaveText('Não');

    await page.screenshot({ path: `${SHOTS}/t8-admin-tabela.png`, fullPage: true });
  });

  test('3. "Selecionar todos" marca e desmarca as caixas de seleção das linhas', async ({ page }) => {
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    const boxes = page.locator('.js-admin-select');
    const total = await boxes.count();
    expect(total).toBeGreaterThanOrEqual(3);

    await page.check('#admin-select-all');
    await expect(page.locator('.js-admin-select:checked')).toHaveCount(total);
    await page.screenshot({ path: `${SHOTS}/t8-admin-selecionar-todos.png`, fullPage: true });

    await boxes.first().uncheck();
    await expect(page.locator('#admin-select-all')).not.toBeChecked();

    await page.check('#admin-select-all');
    await page.uncheck('#admin-select-all');
    await expect(page.locator('.js-admin-select:checked')).toHaveCount(0);
  });

  test('4. Atalho "PDF" abre o resumo de um empreendimento de terceiros, com o botão de download', async ({ page }) => {
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    await page.locator(`tr[data-business-hash="${COMPLETE_HASH}"] .js-admin-pdf`).click();
    await page.waitForURL(`**/dashboard/${COMPLETE_HASH}/resume`);

    await expect(page.locator('body')).toContainText('Sabores da Colina');
    await expect(page.locator('#btnDownloadReport')).toBeVisible();
    await page.screenshot({ path: `${SHOTS}/t8-admin-resumo-de-terceiros.png` });
  });

  test('5. Empreendedor e avaliador recebem 403 e não veem o link; visitante vai ao login', async ({ page, browser }) => {
    for (const userId of [1, 2]) {
      await loginAs(page, userId);
      await expect(page.locator('#admin-link')).toHaveCount(0);

      const response = await page.goto(`${BASE}/admin`);
      expect(response.status()).toBe(403);
    }
    await page.screenshot({ path: `${SHOTS}/t8-admin-403.png` });

    const guest = await browser.newContext();
    const guestPage = await guest.newPage();
    await guestPage.goto(`${BASE}/admin`);
    await guestPage.waitForURL('**/login');
    await guest.close();
  });

  test('6. Tabela continua utilizável no celular', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    await expect(page.locator('#admin-businesses-table')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    await page.screenshot({ path: `${SHOTS}/t8-admin-tabela-celular.png`, fullPage: true });
  });

});
