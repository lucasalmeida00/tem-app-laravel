import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Ids do E2eSeeder: 4 administradora; empreendimento 2 (completo, com CPF preenchido).
const HASH = '0b9f6c1e-3a52-4d7e-9c41-5f2a7d8e1b02';
const CPF = '123.456.789-09';

async function openAdmin(page) {
  await page.goto(`${BASE}/_test_login/4`);
  await page.waitForURL('**/dashboard');
  await page.goto(`${BASE}/admin`);
}

const row = page => page.locator(`tr[data-business-hash="${HASH}"]`);

async function saveCpf(page, value) {
  await row(page).locator('.js-admin-edit').click();
  await page.waitForURL('**/editar');
  await page.fill('#admin-edit-cpf', value);
  return page;
}

// Os cenários dependem um do outro (apagar o CPF, ver o aviso, corrigir): rodam em sequência.
test.describe.configure({ mode: 'serial' });

test.describe('Pendências cadastrais na administração', () => {
  test.use({ viewport: { width: 1280, height: 900 } });

  test('1. Sem CPF do empreendedor: continua "Sim", com aviso e motivo no tooltip', async ({ page }) => {
    await openAdmin(page);
    await expect(row(page).locator('.js-admin-pending')).toHaveCount(0);

    await saveCpf(page, '');
    await page.click('#admin-edit-save');
    await page.waitForURL('**/admin');
    await expect(page.locator('#admin-flash')).toContainText('CPF/CNPJ atualizados no questionário');

    const cell = row(page).locator('[data-col="completo"]');
    await expect(cell.locator('.admin-badge-yes')).toHaveText('Sim');

    const warning = cell.locator('.js-admin-pending');
    await expect(warning).toBeVisible();
    await expect(warning).toHaveAttribute('aria-label', 'Pendência: CPF do empreendedor em branco');

    await warning.hover();
    await expect(page.locator('.tooltip.show')).toContainText('Pendência: CPF do empreendedor em branco');
    await page.waitForTimeout(400); // fim da animação do tooltip, para o screenshot
    await page.screenshot({ path: `${SHOTS}/admin-pendencia-tooltip.png` });
  });

  test('2. Tela de edição mostra a pendência e aplica a máscara do CPF', async ({ page }) => {
    await openAdmin(page);
    await row(page).locator('.js-admin-edit').click();
    await page.waitForURL('**/editar');

    await expect(page.locator('#admin-edit-pending')).toContainText('Pendência: CPF do empreendedor em branco');
    await expect(page.locator('#admin-edit-cnpj')).not.toHaveValue('');

    // A máscara formata o CPF enquanto se digita
    await page.locator('#admin-edit-cpf').pressSequentially('12345678909');
    await expect(page.locator('#admin-edit-cpf')).toHaveValue(CPF);
    await page.screenshot({ path: `${SHOTS}/admin-pendencia-editar.png`, fullPage: true });

    // CPF com dígitos de menos é recusado com mensagem clara
    await page.fill('#admin-edit-cpf', '123');
    await page.click('#admin-edit-save');
    await expect(page.locator('.admin-edit-error')).toContainText('O CPF precisa ter 11 dígitos.');

    await page.fill('#admin-edit-cpf', CPF);
    await page.click('#admin-edit-save');
    await page.waitForURL('**/admin');
  });

  test('3. CPF preenchido: o aviso some e o questionário guarda o valor', async ({ page }) => {
    await openAdmin(page);

    const cell = row(page).locator('[data-col="completo"]');
    await expect(cell.locator('.admin-badge-yes')).toHaveText('Sim');
    await expect(cell.locator('.js-admin-pending')).toHaveCount(0);
    await page.screenshot({ path: `${SHOTS}/admin-pendencia-resolvida.png` });

    await row(page).locator('.js-admin-edit').click();
    await page.waitForURL('**/editar');
    await expect(page.locator('#admin-edit-cpf')).toHaveValue(CPF);
    await expect(page.locator('#admin-edit-pending')).toHaveCount(0);
  });
});
