import { EMAIL_UCASTNIKA, expect, HESLO, test, UCASTNIK } from './pomocne.mjs';

const relace = async (context) => (await context.cookies()).find((cookie) => cookie.name.startsWith('PS0'))?.value;

async function prihlasNaWebu(page, login, heslo) {
  await page.goto('/web/prihlaseni');
  await page.fill('input[name="login"]', login);
  await page.fill('input[name="heslo"]', heslo);
  await pockejNaAltchu(page);
  const relacePredOdeslanim = await relace(page.context());
  await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Přihlásit se', exact: true }).click()]);
  return relacePredOdeslanim;
}

// ALTCHA je proof-of-work, prohlížeč si ho spočítá sám, jen to chvíli trvá
async function pockejNaAltchu(page) {
  await expect(page.locator('input[name="altcha"]')).toHaveValue(/.+/, { timeout: 30_000 });
}

test('přihlášení na web změní ID relace', async ({ page, context }) => {
  const predPrihlasenim = await prihlasNaWebu(page, EMAIL_UCASTNIKA, HESLO);

  await expect(page.locator('body')).toContainText(UCASTNIK);
  const poPrihlaseni = await relace(context);
  expect(predPrihlasenim).toBeTruthy();
  expect(poPrihlaseni).toBeTruthy();
  expect(poPrihlaseni).not.toBe(predPrihlasenim);
});

test('špatné heslo na web nepustí', async ({ page }) => {
  await prihlasNaWebu(page, EMAIL_UCASTNIKA, 'spatne-heslo');

  await expect(page.locator('input[name="heslo"]')).toBeVisible();
  await expect(page.locator('.errorHlaska')).toContainText('Špatné uživatelské jméno nebo heslo');
});

test('bez vyřešené ALTCHY web nepřihlásí ani se správným heslem', async ({ page }) => {
  await page.goto('/web/prihlaseni');
  await page.fill('input[name="login"]', EMAIL_UCASTNIKA);
  await page.fill('input[name="heslo"]', HESLO);
  await page.locator('altcha-widget').evaluate((widget) => widget.remove());

  await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Přihlásit se', exact: true }).click()]);

  await expect(page.locator('.errorHlaska')).toContainText('že nejsi robot');
  await expect(page.locator('input[name="heslo"]')).toBeVisible();
});

test('nový účet jde zaregistrovat a zůstane přihlášený', async ({ page }) => {
  await page.goto('/web/registrace');
  const pole = (jmeno) => page.locator(`[name="registraceFormData[${jmeno}]"]`);
  const udaje = {
    email1_uzivatele: 'e2e-novacek@example.invalid',
    telefon_uzivatele: '777123456',
    jmeno_uzivatele: 'Nováček',
    prijmeni_uzivatele: 'Testovací',
    datum_narozeni: '1990-05-05',
    statni_obcanstvi: 'ČR',
    login_uzivatele: 'e2e-novacek',
    heslo: HESLO,
    heslo_kontrola: HESLO,
  };
  for (const [jmeno, hodnota] of Object.entries(udaje)) {
    await pole(jmeno).fill(hodnota);
  }
  await pole('pohlavi').selectOption('f');
  await pole('zpusob_zobrazeni_na_webu').selectOption('0');
  await page.locator('input[type="checkbox"][required]:visible').check();
  await page.locator('altcha-widget input[type="checkbox"]').evaluate((checkbox) => checkbox.checked || checkbox.click());
  await pockejNaAltchu(page);

  await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Jen vytvořit účet' }).click()]);

  await expect(page.locator('body')).toContainText('e2e-novacek (');
});
