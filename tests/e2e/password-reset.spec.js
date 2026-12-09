import { test, expect } from '@playwright/test';

/**
 * Recuperação de senha de ponta a ponta, lendo o e-mail na caixa de captura local (Mailpit).
 *
 * Usa o usuário 1 do E2eSeeder (empreendedor@example.test, senha inicial "senha-de-teste").
 * O teste troca a senha desse usuário; os demais specs entram por /_test_login/{id} e não dependem dela.
 * Para rodar de novo, zere o banco (db:seed --class=E2eSeeder) e aguarde 1 minuto (limite de um pedido por minuto).
 */
const BASE = process.env.E2E_BASE_URL || 'http://localhost:8090';
const MAILPIT = process.env.E2E_MAILPIT_URL || 'http://localhost:8025';
const SHOTS = 'tests/e2e/screenshots';

const EMAIL = 'empreendedor@example.test';
const OLD_PASSWORD = 'senha-de-teste';
const NEW_PASSWORD = 'nova-senha-e2e-2026';
const UNKNOWN_EMAIL = 'nao-cadastrado@example.test';

const CONFIRMATION = 'Um link para redefinição de senha foi enviado para o seu e-mail. Verifique sua caixa de entrada e a pasta de spam.';
const INVALID_LINK = 'Este link de redefinição de senha é inválido ou expirou.';
const PARTNERS = ['COPPE UFRJ', 'PEP', 'LTDS', 'FAPERJ'];

/** Mensagens do Mailpit para o destinatário, recebidas a partir de `since`. */
async function messagesTo(request, recipient, since) {
  const response = await request.get(`${MAILPIT}/api/v1/search`, { params: { query: `to:${recipient}` } });
  expect(response.ok()).toBeTruthy();
  const { messages } = await response.json();

  return messages.filter(m =>
    m.To.some(to => to.Address === recipient) && new Date(m.Created).getTime() >= since
  );
}

async function waitForEmail(request, recipient, since) {
  let found = [];
  await expect.poll(async () => {
    found = await messagesTo(request, recipient, since);
    return found.length;
  }, { timeout: 15000, message: `e-mail para ${recipient} não chegou ao Mailpit` }).toBeGreaterThan(0);

  const response = await request.get(`${MAILPIT}/api/v1/message/${found[0].ID}`);
  expect(response.ok()).toBeTruthy();
  return response.json();
}

async function requestLink(page, email) {
  await page.goto(`${BASE}/forgot-password`);
  await page.fill('#email', email);
  await page.click('#forgot-submit');
  await expect(page.locator('#forgot-status')).toHaveText(CONFIRMATION);
}

async function tryLogin(page, email, password) {
  await page.goto(`${BASE}/login`);
  await page.fill('#email', email);
  await page.fill('#password', password);
  await page.click('#login-submit');
}

test.describe('Recuperação de senha por e-mail', () => {
  test.use({ viewport: { width: 1280, height: 900 } });

  test('pedido, e-mail, nova senha, login e link de uso único', async ({ page, request }) => {
    const startedAt = Date.now() - 2000;

    // 1) O link do login abre a página de recuperação, no mesmo layout (com o rodapé de parceiros).
    await page.goto(`${BASE}/login`);
    page.on('dialog', () => { throw new Error('O link não deve mais abrir um alert.'); });
    await page.click('a.forgot-password-link');
    await expect(page).toHaveURL(`${BASE}/forgot-password`);
    await expect(page.getByRole('heading', { name: 'Esqueceu a senha?' })).toBeVisible();
    const alts = await page.locator('.auth-footer-partners img').evaluateAll(imgs => imgs.map(i => i.alt));
    expect(alts).toEqual(PARTNERS);
    await page.screenshot({ path: `${SHOTS}/t12-01-pedido.png`, fullPage: true });

    // 2) Pedido com e-mail cadastrado: confirmação genérica.
    await page.fill('#email', EMAIL);
    await page.click('#forgot-submit');
    await expect(page.locator('#forgot-status')).toHaveText(CONFIRMATION);
    await page.screenshot({ path: `${SHOTS}/t12-02-confirmacao.png`, fullPage: true });

    // 3) E-mail capturado no Mailpit: assunto, texto em português, botão e link em texto.
    const mail = await waitForEmail(request, EMAIL, startedAt);
    expect(mail.Subject).toBe('Redefinição de senha - TEM');
    expect(mail.HTML).toContain('Redefinir senha');
    expect(mail.HTML).toContain('60 minutos');
    expect(mail.HTML).toContain(`${BASE}/assets/img/tem-logo.png`);
    expect(mail.Text).toContain('60 minutos');
    expect(mail.Text).toContain('basta ignorar este e-mail');

    const link = mail.Text.match(/https?:\/\/\S+\/reset-password\/\S+/)[0];
    expect(link.startsWith(`${BASE}/reset-password/`)).toBeTruthy();

    await page.goto(`${MAILPIT}/view/${mail.ID}.html`);
    const button = page.getByRole('link', { name: 'Redefinir senha', exact: true });
    await expect(button).toBeVisible();
    expect(await button.getAttribute('href')).toBe(link);
    await expect(page.getByRole('link', { name: link })).toBeVisible();
    const logo = page.locator('img[alt^="TEM"]');
    await expect(logo).toBeVisible();
    expect(await logo.evaluate(img => img.complete && img.naturalWidth > 0)).toBeTruthy();
    await page.screenshot({ path: `${SHOTS}/t12-03-email.png`, fullPage: true });

    // 4) O link do e-mail abre o formulário de nova senha.
    await page.goto(link);
    await expect(page.getByRole('heading', { name: 'Definir nova senha' })).toBeVisible();
    await page.screenshot({ path: `${SHOTS}/t12-04-nova-senha.png`, fullPage: true });

    // 4a) Confirmação diferente: erro em português, senha não muda.
    await page.fill('#password', NEW_PASSWORD);
    await page.fill('#password_confirmation', `${NEW_PASSWORD}-x`);
    await page.click('#reset-submit');
    await expect(page.locator('#reset-errors')).toContainText('As senhas não conferem.');
    await page.screenshot({ path: `${SHOTS}/t12-05-nova-senha-erro.png`, fullPage: true });

    // 5) Troca efetiva: vai ao login com mensagem de sucesso, sem login automático.
    await page.fill('#password', NEW_PASSWORD);
    await page.fill('#password_confirmation', NEW_PASSWORD);
    await page.click('#reset-submit');
    await expect(page).toHaveURL(`${BASE}/login`);
    await expect(page.locator('#login-status')).toHaveText('Senha redefinida com sucesso. Entre com a nova senha.');
    await page.screenshot({ path: `${SHOTS}/t12-06-login-sucesso.png`, fullPage: true });

    await page.goto(`${BASE}/dashboard`);
    await expect(page).toHaveURL(`${BASE}/login`);

    // 6) O link já usado não funciona de novo e oferece pedir outro.
    await page.goto(link);
    await expect(page.locator('#reset-invalid')).toHaveText(INVALID_LINK);
    await expect(page.locator('#reset-form')).toHaveCount(0);
    await page.screenshot({ path: `${SHOTS}/t12-07-link-invalido.png`, fullPage: true });
    await page.click('#request-new-link');
    await expect(page).toHaveURL(`${BASE}/forgot-password`);

    // 7) A senha antiga não entra mais; a nova entra.
    await tryLogin(page, EMAIL, OLD_PASSWORD);
    await expect(page.locator('#login-errors')).toContainText('Credenciais inválidas');
    await tryLogin(page, EMAIL, NEW_PASSWORD);
    await expect(page).toHaveURL(`${BASE}/dashboard`, { timeout: 10000 });
  });

  test('e-mail não cadastrado recebe a mesma resposta e nenhum e-mail é enviado', async ({ page, request }) => {
    const startedAt = Date.now() - 2000;

    await requestLink(page, UNKNOWN_EMAIL);
    await page.screenshot({ path: `${SHOTS}/t12-08-confirmacao-nao-cadastrado.png`, fullPage: true });

    await page.waitForTimeout(3000);
    expect(await messagesTo(request, UNKNOWN_EMAIL, startedAt)).toHaveLength(0);
  });

  test('link com token inválido mostra mensagem clara e opção de pedir novo', async ({ page }) => {
    await page.goto(`${BASE}/reset-password/token-invalido?email=${encodeURIComponent(EMAIL)}`);

    await expect(page.getByRole('heading', { name: 'Link inválido ou expirado' })).toBeVisible();
    await expect(page.locator('#reset-invalid')).toHaveText(INVALID_LINK);
    await expect(page.locator('#request-new-link')).toHaveAttribute('href', `${BASE}/forgot-password`);
    await page.screenshot({ path: `${SHOTS}/t12-09-token-invalido.png`, fullPage: true });
  });
});
