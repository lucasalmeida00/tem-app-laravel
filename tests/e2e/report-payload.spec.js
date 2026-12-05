import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

// Opcional: diretório (fora do repositório) onde os PDFs gerados são salvos como evidência.
const PDF_DIR = process.env.E2E_PDF_DIR || null;

// Dados fictícios do E2eSeeder (usuário 3 é dono dos dois empreendimentos).
const OWNER_ID = 3;
const WITH_PARTNERSHIPS = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';
const WITHOUT_PARTNERSHIPS = '0b9f6c1e-3a52-4d7e-9c41-5f2a7d8e1b02';

/** Conta as páginas de um PDF a partir dos objetos /Type /Page. */
function countPdfPages(buffer) {
  return (buffer.toString('latin1').match(/\/Type\s*\/Page(?![a-zA-Z])/g) || []).length;
}

/**
 * Abre o resumo, clica em "Baixar Relatório" e devolve o payload enviado à API
 * de relatório, a resposta, o PDF baixado e os diálogos de erro exibidos (se houver).
 */
async function downloadReport(page, hash, pdfName) {
  const dialogs = [];
  page.on('dialog', async dialog => {
    dialogs.push(dialog.message());
    await dialog.dismiss();
  });

  await page.goto(`${BASE}/_test_login/${OWNER_ID}`);
  await page.goto(`${BASE}/dashboard/${hash}/resume`);
  await expect(page.locator('h1.tem-title')).toBeVisible();

  const [request, download] = await Promise.all([
    page.waitForRequest(req => req.url().includes('/api/report/download') && req.method() === 'POST'),
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Baixar Relatório' }).click(),
  ]);

  const response = await request.response();
  const pdf = fs.readFileSync(await download.path());

  if (PDF_DIR) {
    fs.mkdirSync(PDF_DIR, { recursive: true });
    fs.writeFileSync(path.join(PDF_DIR, pdfName), pdf);
  }

  return { payload: request.postDataJSON(), response, pdf, filename: download.suggestedFilename(), dialogs };
}

test.describe('Relatório em PDF: payload montado a partir do resumo', () => {
  test.use({ viewport: { width: 1280, height: 900 } });

  test('empreendimento com parcerias envia parcerias por ano, contatos, linha do tempo e modelo de negócios', async ({ page }) => {
    const { payload, response, pdf, dialogs } = await downloadReport(page, WITH_PARTNERSHIPS, 't5-com-parcerias.pdf');

    // Parcerias: cada uma no ano correto (ano com um único item vira texto, como antes).
    expect(payload.partnerships).toEqual({
      2021: 'Parceria com a Horta Comunitária Fictícia para fornecimento de hortaliças.',
      2024: [
        'Parceria com a Associação de Moradores Fictícia para entregas no bairro.',
        'Parceria com o Instituto Exemplo para capacitação de jovens cozinheiros.',
      ],
    });

    // Contatos exibidos no topo do resumo.
    expect(payload.Contacts.site).toBe('www.saboresdacolina.example.test');
    expect(payload.Contacts.instagram).toBe('@saboresdacolina');

    // Linha do tempo e modelo de negócios continuam chegando.
    expect(payload.titleDocument).toBeTruthy();
    const timelineYears = Object.keys(payload.Timeline);
    expect(timelineYears.length).toBeGreaterThan(0);
    for (const year of timelineYears) {
      expect(year).toMatch(/^\d{4}$/);
      expect(payload.Timeline[year].length).toBeGreaterThan(0);
    }
    const sections = Object.keys(payload.BusinessModel);
    expect(sections.length).toBeGreaterThan(0);
    for (const section of sections) {
      expect(payload.BusinessModel[section].length).toBeGreaterThan(0);
    }

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('application/pdf');
    expect(countPdfPages(pdf)).toBeGreaterThan(0);
    expect(dialogs).toEqual([]);

    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: `${SHOTS}/t5-resumo-com-parcerias.png`, fullPage: true });

    // Evidência da seção de parcerias do relatório: o mesmo payload, no HTML que vira o PDF.
    const preview = await page.request.post(`${BASE}/api/report/preview`, { data: payload });
    expect(preview.status()).toBe(200);
    await page.setContent(await preview.text());
    const partnershipsSection = page.locator('section', { has: page.getByRole('heading', { name: 'Parcerias' }) });
    await expect(partnershipsSection).toContainText('2021');
    await expect(partnershipsSection).toContainText('Parceria com a Horta Comunitária Fictícia');
    await expect(partnershipsSection).toContainText('2024');
    await expect(partnershipsSection).toContainText('Parceria com o Instituto Exemplo');
    await partnershipsSection.screenshot({ path: `${SHOTS}/t5-relatorio-secao-parcerias.png` });
  });

  test('empreendimento sem parcerias envia partnerships vazio e gera o PDF sem erro', async ({ page }) => {
    const withPartnerships = await downloadReport(page, WITH_PARTNERSHIPS, 't5-com-parcerias.pdf');
    const { payload, response, pdf, dialogs } = await downloadReport(page, WITHOUT_PARTNERSHIPS, 't5-sem-parcerias.pdf');

    expect(payload.partnerships).toEqual({});
    expect(payload.Contacts.site).toBe('www.costuraviva.example.test');
    expect(payload.Contacts.instagram).toBe('@costuraviva.ficticio');
    expect(Object.keys(payload.Timeline).length).toBeGreaterThan(0);
    expect(Object.keys(payload.BusinessModel).length).toBeGreaterThan(0);

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('application/pdf');
    expect(withPartnerships.dialogs.concat(dialogs)).toEqual([]);

    // Sem parcerias não há a página extra (em branco) no fim do relatório.
    expect(countPdfPages(pdf)).toBe(countPdfPages(withPartnerships.pdf) - 1);

    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: `${SHOTS}/t5-resumo-sem-parcerias.png`, fullPage: true });
  });
});
