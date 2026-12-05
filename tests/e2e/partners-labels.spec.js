import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const SHOTS = 'tests/e2e/screenshots';

const PARTNERS = ['COPPE UFRJ', 'PEP', 'LTDS', 'FAPERJ'];

const DESKTOP = { width: 1280, height: 800 };
const MOBILE = { width: 375, height: 812 };

const PUBLIC_PAGES = [
  { name: 'home pública', slug: 'home', path: '/', container: '.partners' },
  { name: 'login', slug: 'login', path: '/login', container: '.auth-footer-partners' },
  { name: 'cadastro', slug: 'cadastro', path: '/signup', container: '.auth-footer-partners' },
];

/**
 * Verifica que as logos dos parceiros aparecem na ordem combinada, carregadas,
 * sem distorção (proporção original preservada) e sem corte (dentro da largura da tela).
 */
async function expectPartnerLogos(page, container, viewport) {
  const logos = page.locator(`${container} img`);
  await expect(logos).toHaveCount(PARTNERS.length);

  const alts = await logos.evaluateAll(imgs => imgs.map(img => img.getAttribute('alt')));
  expect(alts).toEqual(PARTNERS);

  for (let i = 0; i < PARTNERS.length; i++) {
    const logo = logos.nth(i);
    await logo.scrollIntoViewIfNeeded();
    await expect(logo).toBeVisible();

    const info = await logo.evaluate(img => {
      const rect = img.getBoundingClientRect();
      return {
        naturalWidth: img.naturalWidth,
        naturalHeight: img.naturalHeight,
        width: rect.width,
        height: rect.height,
        left: rect.left,
        right: rect.right,
      };
    });

    // Imagem carregada
    expect(info.naturalWidth, `${PARTNERS[i]} carregada`).toBeGreaterThan(0);

    // Sem distorção: a caixa renderizada mantém a proporção da imagem original
    const naturalRatio = info.naturalWidth / info.naturalHeight;
    const renderedRatio = info.width / info.height;
    expect(Math.abs(renderedRatio - naturalRatio) / naturalRatio, `${PARTNERS[i]} sem distorção`).toBeLessThan(0.03);

    // Sem corte: inteira dentro da largura da tela
    expect(info.left, `${PARTNERS[i]} não cortada à esquerda`).toBeGreaterThanOrEqual(0);
    expect(info.right, `${PARTNERS[i]} não cortada à direita`).toBeLessThanOrEqual(viewport.width);
  }

  // Mesmo tamanho (altura) para todas as logos
  const heights = await logos.evaluateAll(imgs => imgs.map(img => Math.round(img.getBoundingClientRect().height)));
  expect(new Set(heights).size, `alturas iguais: ${heights.join(', ')}`).toBe(1);

  // A página não ganha rolagem horizontal por causa das logos
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(0);
}

test.describe('Ticket #6: logo do PEP nos parceiros e rótulos da home logada', () => {

  for (const pg of PUBLIC_PAGES) {
    test(`${pg.name}: quatro logos na ordem COPPE, PEP, LTDS, FAPERJ (desktop)`, async ({ page }) => {
      await page.setViewportSize(DESKTOP);
      await page.goto(BASE + pg.path);
      await expectPartnerLogos(page, pg.container, DESKTOP);
      await page.locator(pg.container).scrollIntoViewIfNeeded();
      await page.screenshot({ path: `${SHOTS}/t6-${pg.slug}-parceiros-desktop.png` });
    });

    test(`${pg.name}: logos não cortam nem distorcem no celular (375px)`, async ({ page }) => {
      await page.setViewportSize(MOBILE);
      await page.goto(BASE + pg.path);
      await expectPartnerLogos(page, pg.container, MOBILE);
      await page.locator(pg.container).scrollIntoViewIfNeeded();
      await page.screenshot({ path: `${SHOTS}/t6-${pg.slug}-parceiros-celular.png` });
    });
  }

  test('home logada: cards de apresentação com os novos rótulos', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await page.goto(BASE + '/_test_login/3');
    await page.waitForURL('**/dashboard');

    const items = page.locator('.dashboard-features-list .dashboard-feature-item');
    await expect(items).toHaveCount(3);
    const labels = (await items.allInnerTexts()).map(t => t.trim());
    expect(labels).toEqual(['Linha do tempo', 'Modelo de Negócios', 'Parcerias']);

    await page.screenshot({ path: `${SHOTS}/t6-home-logada-rotulos.png` });
  });

  test('questionário: o card 15 continua "Rede de Parcerias"', async ({ page }) => {
    const source = await page.request.get(BASE + '/assets/js/forms/rede-de-parcerias-form.js');
    expect(source.ok()).toBeTruthy();
    expect(await source.text()).toContain('Rede de Parcerias');
  });
});
