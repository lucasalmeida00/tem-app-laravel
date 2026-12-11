import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Ids do E2eSeeder: 1 empreendedora (dona do empreendimento inativo), 4 administradora.
const ACTIVE_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';
const INACTIVE_HASH = '2f8a4c61-9b3e-4d17-8a5c-6e0d1f7b4c04';
const INACTIVE_NAME = 'Brechó Encerrado (fictício)';

async function loginAs(page, userId) {
  await page.goto(`${BASE}/_test_login/${userId}`);
  await page.waitForURL('**/dashboard');
}

const row = (page, hash) => page.locator(`tr[data-business-hash="${hash}"]`);
const filter = (page, status) => page.locator(`#admin-status-filter [data-status="${status}"]`);

test.describe('Administração: filtro de situação (ativos / inativos / todos)', () => {

  test('1. Por padrão a lista mostra só os ativos, com o filtro "Ativos" marcado', async ({ page }) => {
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    await expect(page.locator('#admin-status-filter a')).toHaveText([/^\s*Ativos\s+\d+\s*$/, /^\s*Inativos\s+\d+\s*$/, /^\s*Todos\s+\d+\s*$/]);
    await expect(filter(page, 'ativos')).toHaveAttribute('aria-current', 'true');
    await expect(filter(page, 'inativos')).not.toHaveAttribute('aria-current', 'true');

    await expect(row(page, ACTIVE_HASH)).toHaveCount(1);
    await expect(row(page, INACTIVE_HASH)).toHaveCount(0);
    await expect(page.locator('tr[data-business-status="inativo"]')).toHaveCount(0);
    await expect(page.locator('#admin-businesses-table thead')).not.toContainText('Situação');

    await page.screenshot({ path: `${SHOTS}/admin-filtro-ativos-padrao.png`, fullPage: true });
  });

  test('2. "Inativos" lista só os excluídos, sem seleção, exportação nem ações', async ({ page }) => {
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    await filter(page, 'inativos').click();
    await page.waitForURL('**/admin?status=inativos');
    await expect(filter(page, 'inativos')).toHaveAttribute('aria-current', 'true');

    const inactive = row(page, INACTIVE_HASH);
    await expect(inactive.locator('[data-col="nome"]')).toHaveText(INACTIVE_NAME);
    await expect(inactive.locator('[data-col="dono"]')).toContainText('Ana Empreendedora (fictícia)');
    await expect(inactive.locator('[data-col="situacao"] .admin-badge')).toHaveText('Inativo');
    await expect(inactive.locator('[data-col="situacao"]')).toContainText(/Excluído em \d{2}\/\d{2}\/\d{4}/);

    await expect(row(page, ACTIVE_HASH)).toHaveCount(0);
    await expect(page.locator('tr[data-business-status="ativo"]')).toHaveCount(0);
    await expect(page.locator('.js-admin-select')).toHaveCount(0);
    await expect(page.locator('#admin-select-all')).toHaveCount(0);
    await expect(page.locator('#admin-export-button')).toHaveCount(0);
    await expect(page.locator('.js-admin-pdf, .js-admin-edit')).toHaveCount(0);

    const total = await page.locator('#admin-businesses-table tbody tr').count();
    await expect(filter(page, 'inativos').locator('.admin-filter-count')).toHaveText(String(total));

    await page.screenshot({ path: `${SHOTS}/admin-filtro-inativos.png`, fullPage: true });
  });

  test('3. "Todos" mostra ativos e inativos; só os ativos têm seleção e ações', async ({ page }) => {
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);

    await filter(page, 'todos').click();
    await page.waitForURL('**/admin?status=todos');

    await expect(row(page, ACTIVE_HASH).locator('[data-col="situacao"]')).toHaveText('Ativo');
    await expect(row(page, ACTIVE_HASH).locator('.js-admin-pdf')).toHaveCount(1);
    await expect(row(page, INACTIVE_HASH).locator('[data-col="situacao"] .admin-badge')).toHaveText('Inativo');
    await expect(row(page, INACTIVE_HASH).locator('.js-admin-select, .js-admin-pdf, .js-admin-edit')).toHaveCount(0);

    const active = await page.locator('tr[data-business-status="ativo"]').count();
    await page.check('#admin-select-all');
    await expect(page.locator('.js-admin-select:checked')).toHaveCount(active);

    await page.screenshot({ path: `${SHOTS}/admin-filtro-todos.png`, fullPage: true });

    // Volta ao padrão
    await filter(page, 'ativos').click();
    await page.waitForURL(url => url.pathname === '/admin' && url.search === '');
    await expect(row(page, INACTIVE_HASH)).toHaveCount(0);
  });

  test('4. Empreendimento excluído pelo dono some do painel dele e passa para "Inativos"', async ({ page }) => {
    const name = `Teste Filtro Inativos ${Date.now()}`;

    await loginAs(page, 1);
    await page.click('[data-bs-target="#newBusinessModal"]');
    await page.waitForSelector('#newBusinessModal.show');
    await page.fill('#business_name', name);
    await Promise.all([
      page.waitForResponse(resp => resp.url().includes('/dashboard/business') && resp.request().method() === 'POST'),
      page.click('#new-business-submit'),
    ]);
    await page.waitForURL('**/dashboard');

    const card = page.locator('.business-card-item', { hasText: name });
    await expect(card).toBeVisible();
    await card.locator('.js-delete-business').click();
    await page.waitForSelector('#deleteBusinessModal.show');
    await Promise.all([
      page.waitForResponse(resp => resp.request().method() === 'DELETE'),
      page.click('#confirm-delete-business'),
    ]);

    // Não aparece mais para o dono, nem depois de recarregar
    await expect(page.locator('.business-card-item', { hasText: name })).toHaveCount(0);
    await page.reload();
    await expect(page.locator('.business-card-item', { hasText: name })).toHaveCount(0);
    await expect(page.locator('.business-card-item', { hasText: INACTIVE_NAME })).toHaveCount(0);
    await page.screenshot({ path: `${SHOTS}/admin-filtro-painel-do-dono-sem-excluido.png`, fullPage: true });

    // Administração: fora dos ativos, dentro dos inativos
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin`);
    await expect(page.locator('#admin-businesses-table tbody tr', { hasText: name })).toHaveCount(0);

    await page.goto(`${BASE}/admin?status=inativos`);
    const deleted = page.locator('#admin-businesses-table tbody tr', { hasText: name });
    await expect(deleted).toHaveCount(1);
    await expect(deleted.locator('[data-col="situacao"] .admin-badge')).toHaveText('Inativo');
    await deleted.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${SHOTS}/admin-filtro-excluido-pelo-dono.png`, fullPage: true });
  });

  test('5. Filtro e lista de inativos continuam utilizáveis no celular', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await loginAs(page, 4);
    await page.goto(`${BASE}/admin?status=todos`);

    await expect(page.locator('#admin-status-filter')).toBeVisible();
    await expect(page.locator('#admin-businesses-table')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    await page.screenshot({ path: `${SHOTS}/admin-filtro-celular.png`, fullPage: true });
  });

});
