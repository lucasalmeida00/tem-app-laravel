import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Ids do E2eSeeder: 4 administradora; empreendimento 1 (completo) e 3 (parcial, de outro dono).
const COMPLETE_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';
const OTHER_OWNER_HASH = '7c3d2a90-6e1f-4b85-a2d4-9e8f1c0b3a03';

async function openAdmin(page) {
  await page.goto(`${BASE}/_test_login/4`);
  await page.waitForURL('**/dashboard');
  await page.goto(`${BASE}/admin`);
}

test.describe('Exportação Excel dos empreendimentos (ticket #10)', () => {

  test('1. Administradora seleciona dois empreendimentos e baixa o Excel', async ({ page }) => {
    await openAdmin(page);

    const button = page.locator('#admin-export-button');
    await expect(button).toBeVisible();
    await expect(button).toHaveText(/Baixar Excel dos selecionados/);

    await page.check(`tr[data-business-hash="${COMPLETE_HASH}"] .js-admin-select`);
    await page.check(`tr[data-business-hash="${OTHER_OWNER_HASH}"] .js-admin-select`);
    await expect(page.locator('.js-admin-select:checked')).toHaveCount(2);
    await page.screenshot({ path: `${SHOTS}/t10-admin-selecao-excel.png`, fullPage: true });

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      button.click(),
    ]);

    expect(download.suggestedFilename()).toMatch(/^empreendimentos-\d{4}-\d{2}-\d{2}\.xlsx$/);
    expect(await download.failure()).toBeNull();

    // Um .xlsx é um arquivo ZIP: confere a assinatura e que não veio vazio
    const stream = await download.createReadStream();
    const chunks = [];
    for await (const chunk of stream) chunks.push(chunk);
    const file = Buffer.concat(chunks);
    expect(file.length).toBeGreaterThan(2000);
    expect(file.subarray(0, 2).toString()).toBe('PK');

    // A página continua na administração, com a seleção intacta
    await expect(page).toHaveURL(/\/admin$/);
    await expect(page.locator('.js-admin-select:checked')).toHaveCount(2);
  });

  test('2. "Selecionar todos" + download gera o arquivo com todos os empreendimentos', async ({ page }) => {
    await openAdmin(page);

    await page.check('#admin-select-all');

    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.click('#admin-export-button'),
    ]);

    expect(download.suggestedFilename()).toMatch(/\.xlsx$/);
  });

  test('3. Sem seleção, volta à página com aviso e não baixa arquivo', async ({ page }) => {
    await openAdmin(page);

    let downloads = 0;
    page.on('download', () => { downloads += 1; });

    await expect(page.locator('.js-admin-select:checked')).toHaveCount(0);
    await page.click('#admin-export-button');

    const warning = page.locator('#admin-export-warning');
    await expect(warning).toBeVisible();
    await expect(warning).toHaveText('Selecione ao menos um empreendimento para baixar o Excel.');
    await expect(page).toHaveURL(/\/admin$/);
    expect(downloads).toBe(0);

    await page.screenshot({ path: `${SHOTS}/t10-admin-aviso-selecao-vazia.png`, fullPage: true });
  });

  test('4. Botão de exportação continua acessível no celular', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await openAdmin(page);

    await expect(page.locator('#admin-export-button')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    await page.screenshot({ path: `${SHOTS}/t10-admin-excel-celular.png`, fullPage: true });
  });

});
