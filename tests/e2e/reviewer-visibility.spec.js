import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Dados do E2eSeeder: usuário 2 = avaliador FAPERJ, usuário 5 = avaliador sem tipo.
// Empreendimento 1 (FAPERJ), 2 (sem tipo) e 3 (tipo OUTRO).
const FAPERJ_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';
const NO_TYPE_HASH = '0b9f6c1e-3a52-4d7e-9c41-5f2a7d8e1b02';
const OTHER_TYPE_HASH = '7c3d2a90-6e1f-4b85-a2d4-9e8f1c0b3a03';

test.describe('Visibilidade do avaliador por tipo de empreendimento (ticket #7)', () => {

  test('1. Avaliador FAPERJ lista só o empreendimento FAPERJ e vê a Análise Conjunta', async ({ page }) => {
    await page.goto(BASE + '/_test_login/2');
    await page.waitForURL('**/dashboard');

    await expect(page.getByText('Sabores da Colina')).toBeVisible();
    await expect(page.getByText('Costura Viva Ateliê')).toHaveCount(0);
    await expect(page.getByText('Oficina Recicla Bairro')).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Ver mais' })).toHaveCount(1);
    await expect(page.getByRole('heading', { name: 'Análise Conjunta' })).toBeVisible();

    await page.screenshot({ path: `${SHOTS}/t7-avaliador-faperj-lista.png`, fullPage: true });
  });

  test('2. Avaliador FAPERJ abre o resumo do empreendimento FAPERJ', async ({ page }) => {
    await page.goto(BASE + '/_test_login/2');
    await page.waitForURL('**/dashboard');

    await page.getByRole('link', { name: 'Ver mais' }).click();
    await page.waitForURL(`**/dashboard/${FAPERJ_HASH}/resume`);
    await expect(page.getByText('Sabores da Colina').first()).toBeVisible();

    await page.screenshot({ path: `${SHOTS}/t7-avaliador-faperj-resumo-permitido.png` });
  });

  test('3. Avaliador FAPERJ é barrado no resumo de outro tipo e de empreendimento sem tipo', async ({ page }) => {
    await page.goto(BASE + '/_test_login/2');
    await page.waitForURL('**/dashboard');

    for (const hash of [OTHER_TYPE_HASH, NO_TYPE_HASH]) {
      await page.goto(`${BASE}/dashboard/${hash}/resume`);
      // Mesma resposta do acesso não autorizado: volta para o painel do avaliador
      await expect(page).toHaveURL(BASE + '/dashboard');
      await expect(page.getByRole('heading', { name: 'Empreendimentos' })).toBeVisible();
      await expect(page.getByText('Oficina Recicla Bairro')).toHaveCount(0);
      await expect(page.getByText('Costura Viva Ateliê')).toHaveCount(0);
    }

    await page.screenshot({ path: `${SHOTS}/t7-avaliador-faperj-resumo-bloqueado.png`, fullPage: true });
  });

  test('4. Avaliador sem tipo vê lista vazia, sem Análise Conjunta', async ({ page }) => {
    await page.goto(BASE + '/_test_login/5');
    await page.waitForURL('**/dashboard');

    await expect(page.getByText('Nenhum empreendimento encontrado para avaliação.')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Ver mais' })).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Análise Conjunta' })).toHaveCount(0);

    await page.goto(`${BASE}/dashboard/${FAPERJ_HASH}/resume`);
    await expect(page).toHaveURL(BASE + '/dashboard');

    await page.screenshot({ path: `${SHOTS}/t7-avaliador-sem-tipo-lista-vazia.png`, fullPage: true });
  });
});
