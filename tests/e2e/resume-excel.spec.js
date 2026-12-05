import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Ids do E2eSeeder: 3 dono do empreendimento completo, 4 administradora.
const COMPLETE_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';

async function openResume(page, userId) {
  await page.goto(`${BASE}/_test_login/${userId}`);
  await page.waitForURL('**/dashboard');
  await page.goto(`${BASE}/dashboard/${COMPLETE_HASH}/resume`);
}

test.describe('Excel na página de resumo do empreendimento', () => {

  test('1. Administradora baixa o Excel do empreendimento pelo resumo', async ({ page }) => {
    await openResume(page, 4);

    const button = page.locator('#btnDownloadExcel');
    await expect(page.locator('#btnDownloadReport')).toBeVisible();
    await expect(button).toBeVisible();
    await expect(button).toHaveText(/Baixar Excel/);
    await page.screenshot({ path: `${SHOTS}/resumo-botao-excel-admin.png` });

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
  });

  test('2. Dono que não é administrador não vê o botão de Excel', async ({ page }) => {
    await openResume(page, 3);

    await expect(page.locator('#btnDownloadReport')).toBeVisible();
    await expect(page.locator('#btnDownloadExcel')).toHaveCount(0);
    await page.screenshot({ path: `${SHOTS}/resumo-sem-botao-excel-dono.png` });
  });
});
