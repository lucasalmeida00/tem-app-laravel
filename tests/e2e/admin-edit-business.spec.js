import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Ids do E2eSeeder: 2 avaliador FAPERJ, 3 dono dos empreendimentos 1 e 2, 4 administradora.
const ADMIN_ID = 4;
const REVIEWER_ID = 2;
const OWNER_ID = 3;

// Empreendimento 2 do seeder: nasce sem tipo e sem resumo do empreendimento.
const HASH = '0b9f6c1e-3a52-4d7e-9c41-5f2a7d8e1b02';
const NAME = 'Costura Viva Ateliê';

const RESUME_LINE_1 = 'Ateliê fictício de costura acompanhado pela coordenação.';
const RESUME_LINE_2 = 'Segunda linha da síntese, com <b>marcação</b> que deve aparecer como texto.';
const RESUME = `${RESUME_LINE_1}\n${RESUME_LINE_2}`;

async function loginAs(page, userId) {
  await page.goto(`${BASE}/_test_login/${userId}`);
  await page.waitForURL('**/dashboard');
}

const row = page => page.locator(`tr[data-business-hash="${HASH}"]`);

// Os cenários dependem um do outro (editar, conferir, desfazer): rodam em sequência.
test.describe.configure({ mode: 'serial' });

test.describe('Edição de tipo e resumo do empreendimento (ticket #9)', () => {
  test.use({ viewport: { width: 1280, height: 900 } });

  test('1. Antes da edição o avaliador FAPERJ não enxerga o empreendimento sem tipo', async ({ page }) => {
    await loginAs(page, REVIEWER_ID);
    await expect(page.locator('body')).not.toContainText(NAME);

    await page.goto(`${BASE}/dashboard/${HASH}/resume`);
    await page.waitForURL('**/dashboard');
  });

  test('2. Administradora edita tipo e resumo de um empreendimento sem tipo e vê a confirmação', async ({ page }) => {
    await loginAs(page, ADMIN_ID);
    await page.goto(`${BASE}/admin`);

    await expect(row(page).locator('[data-col="tipo"]')).toHaveText('—');
    await row(page).locator('.js-admin-edit').click();
    await page.waitForURL(`**/admin/empreendimentos/${HASH}/editar`);

    await expect(page.locator('#admin-edit-business-name')).toHaveText(NAME);
    const type = page.locator('#admin-edit-type');
    await expect(type).toHaveValue('');
    await expect(page.locator('#admin-edit-resume')).toHaveValue('');

    // Sugestão dos tipos já existentes na base
    await expect(type).toHaveAttribute('list', 'admin-edit-type-options');
    const options = await page.locator('#admin-edit-type-options option').evaluateAll(els => els.map(el => el.value));
    expect(options).toEqual(['FAPERJ', 'OUTRO']);

    await type.fill('  FAPERJ ');
    await page.locator('#admin-edit-resume').fill(RESUME);
    await page.screenshot({ path: `${SHOTS}/t9-admin-editar-formulario.png`, fullPage: true });

    await page.locator('#admin-edit-save').click();
    await page.waitForURL('**/admin');

    await expect(page.locator('#admin-flash')).toContainText(`Tipo e resumo de "${NAME}" foram salvos.`);
    await expect(row(page).locator('[data-col="tipo"]')).toHaveText('FAPERJ');
    await page.screenshot({ path: `${SHOTS}/t9-admin-confirmacao.png`, fullPage: true });

    // A confirmação é de uso único (flash)
    await page.reload();
    await expect(page.locator('#admin-flash')).toHaveCount(0);
  });

  test('3. Envio sem token CSRF é recusado e não grava', async ({ page }) => {
    await loginAs(page, ADMIN_ID);

    const response = await page.request.put(`${BASE}/admin/empreendimentos/${HASH}`, {
      form: { type: 'OUTRO', business_resume: 'Sem token' },
    });
    expect(response.status()).toBe(419);

    await page.goto(`${BASE}/admin`);
    await expect(row(page).locator('[data-col="tipo"]')).toHaveText('FAPERJ');
  });

  test('4. Avaliador FAPERJ passa a ver o empreendimento na lista e lê o resumo', async ({ page }) => {
    await loginAs(page, REVIEWER_ID);

    await expect(page.locator('body')).toContainText(NAME);
    await page.screenshot({ path: `${SHOTS}/t9-avaliador-lista-com-empreendimento.png`, fullPage: true });

    await page.goto(`${BASE}/dashboard/${HASH}/resume`);
    await expect(page.locator('h1.tem-title')).toBeVisible();

    const section = page.locator('.summary-section');
    await expect(section).toBeVisible();
    await expect(section.locator('.resume-section-title')).toHaveText('Descrição do Empreendimento');

    const text = section.locator('.summary-text');
    await expect(text).toContainText(RESUME_LINE_1);
    // HTML escapado: a marcação aparece como texto e não vira elemento
    await expect(text).toContainText('<b>marcação</b>');
    await expect(text.locator('b')).toHaveCount(0);
    // Quebra de linha preservada: o parágrafo ocupa mais de uma linha
    expect(await text.evaluate(el => el.textContent)).toBe(RESUME);
    expect(await text.evaluate(el => getComputedStyle(el).whiteSpace)).toBe('pre-line');

    await page.screenshot({ path: `${SHOTS}/t9-avaliador-resumo-do-empreendimento.png`, fullPage: true });
  });

  test('5. Relatório baixado pelo avaliador leva o resumo do empreendimento no campo summary', async ({ page }) => {
    await loginAs(page, REVIEWER_ID);
    await page.goto(`${BASE}/dashboard/${HASH}/resume`);

    const [request] = await Promise.all([
      page.waitForRequest(req => req.url().includes('/api/report/download') && req.method() === 'POST'),
      page.waitForEvent('download'),
      page.getByRole('button', { name: 'Baixar Relatório' }).click(),
    ]);

    const response = await request.response();
    expect(response.status()).toBe(200);
    // O script normaliza espaços: a quebra de linha vira um espaço no PDF (comportamento já existente)
    expect(request.postDataJSON().summary).toBe(`${RESUME_LINE_1} ${RESUME_LINE_2}`);
  });

  test('6. Administradora também lê o resumo do empreendimento na página de resumo', async ({ page }) => {
    await loginAs(page, ADMIN_ID);
    await page.goto(`${BASE}/dashboard/${HASH}/resume`);

    await expect(page.locator('.summary-section .summary-text')).toContainText(RESUME_LINE_1);
    await page.screenshot({ path: `${SHOTS}/t9-admin-resumo-do-empreendimento.png`, fullPage: true });
  });

  test('7. O dono não vê a seção do resumo do empreendimento', async ({ page }) => {
    await loginAs(page, OWNER_ID);
    await page.goto(`${BASE}/dashboard/${HASH}/resume`);

    await expect(page.locator('h1.tem-title')).toBeVisible();
    await expect(page.locator('.summary-section')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Descrição do Empreendimento');
    await expect(page.locator('body')).not.toContainText(RESUME_LINE_1);
    await page.screenshot({ path: `${SHOTS}/t9-dono-sem-resumo-do-empreendimento.png`, fullPage: true });
  });

  test('8. Tipo com mais de 50 caracteres é recusado com mensagem', async ({ page }) => {
    await loginAs(page, ADMIN_ID);
    await page.goto(`${BASE}/admin/empreendimentos/${HASH}/editar`);

    // Contorna o maxlength do navegador para exercitar a validação do servidor
    await page.locator('#admin-edit-type').evaluate(el => {
      el.removeAttribute('maxlength');
      el.value = 'T'.repeat(51);
    });
    await page.locator('#admin-edit-save').click();

    await page.waitForURL(`**/admin/empreendimentos/${HASH}/editar`);
    await expect(page.locator('.admin-edit-error')).toHaveText('O tipo pode ter no máximo 50 caracteres.');
    await page.screenshot({ path: `${SHOTS}/t9-admin-editar-validacao.png`, fullPage: true });
  });

  test('9. Administradora remove o tipo e limpa o resumo; o avaliador deixa de ver', async ({ page }) => {
    await loginAs(page, ADMIN_ID);
    await page.goto(`${BASE}/admin/empreendimentos/${HASH}/editar`);

    await expect(page.locator('#admin-edit-type')).toHaveValue('FAPERJ');
    await expect(page.locator('#admin-edit-resume')).toHaveValue(RESUME);

    await page.locator('#admin-edit-type').fill('');
    await page.locator('#admin-edit-resume').fill('');
    await page.locator('#admin-edit-save').click();
    await page.waitForURL('**/admin');

    await expect(page.locator('#admin-flash')).toBeVisible();
    await expect(row(page).locator('[data-col="tipo"]')).toHaveText('—');
    await page.screenshot({ path: `${SHOTS}/t9-admin-tipo-removido.png`, fullPage: true });

    // Sem resumo, a seção some até para a administradora
    await page.goto(`${BASE}/dashboard/${HASH}/resume`);
    await expect(page.locator('h1.tem-title')).toBeVisible();
    await expect(page.locator('.summary-section')).toHaveCount(0);

    await loginAs(page, REVIEWER_ID);
    await expect(page.locator('body')).not.toContainText(NAME);
  });
});
