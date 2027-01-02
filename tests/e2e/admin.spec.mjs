import {
  expect, ID_UCASTNIKA, ID_ZLEHO, odesliFormular, prihlasDoAdminu, SPRAVCE, test, VYPRAVEC, vyberUzivatele,
} from './pomocne.mjs';

const pole = (page) => page.locator('input[name="loginNAdm"]');

/** Zlá přezdívka a jméno se nikde nesmí stát prvkem stránky ani spustit svůj kód. */
async function ocekavejNeskodnyVypis(page) {
  await expect(page.locator('img[src="x"], [data-xss]')).toHaveCount(0);
  expect(await page.evaluate(() => window.__xss)).toBeUndefined();
}

test('špatné heslo do adminu nepustí', async ({ page }) => {
  await prihlasDoAdminu(page, SPRAVCE, 'spatne-heslo');

  await expect(page.locator('body')).toContainText('Chybné přihlašovací jméno nebo heslo');
  await expect(pole(page)).toBeVisible();
});

test.describe('správce', () => {
  test.beforeEach(async ({ page }) => {
    await prihlasDoAdminu(page, SPRAVCE);
    await expect(pole(page)).toHaveCount(0);
  });

  for (const stranka of ['uzivatel', 'infopult', 'prava']) {
    test(`zlá přezdívka se na stránce ${stranka} vypíše jako text`, async ({ page }) => {
      await vyberUzivatele(page, ID_ZLEHO);
      await page.goto(`/admin/${stranka}`);

      await expect(page.locator('body')).toContainText('<img src=x onerror=');
      await ocekavejNeskodnyVypis(page);
    });
  }

  for (const adresa of ['uzivatel?pokoj=', 'infopult?pokoj=', 'prezence?cas=']) {
    test(`parametr v adrese ${adresa} se nestane HTML`, async ({ page }) => {
      await page.goto(`/admin/${adresa}${encodeURIComponent('"><img src=x onerror="window.__xss=1">')}`);

      // hodnota se musí vypsat jako text, jinak by prošla i stránka, která ji vůbec neukáže
      await expect(page.locator('body')).toContainText('"><img src=x onerror=');
      await ocekavejNeskodnyVypis(page);
    });
  }

  test('roli jde přidat a odebrat kliknutím', async ({ page }) => {
    await vyberUzivatele(page, ID_UCASTNIKA);
    await page.goto('/admin/prava');

    // kladná ID mají trvalé role, které zakládají migrace
    const posadit = page.locator('button[name="posad"]:not([value^="-"])').first();
    const idRole = await posadit.getAttribute('value');
    await page.locator(`button[name="posad"][value="${idRole}"]`).click();
    await page.locator(`button[name="sesad"][value="${idRole}"]`).click();

    await expect(page.locator(`button[name="posad"][value="${idRole}"]`)).toBeVisible();
  });

  test('osobní údaje jdou uložit formulářem', async ({ page }) => {
    await vyberUzivatele(page, ID_UCASTNIKA);
    const mesto = page.locator('input[name="udaj[mesto_uzivatele]"]');

    await page.locator('#osobni_udaje [onclick*="submit-btn"]').first().click();
    await mesto.fill('Zkušební Lhota');
    await Promise.all([page.waitForNavigation(), page.locator('input[name="zmenitUdaj"]').click()]);
    await page.reload();

    await expect(mesto).toHaveValue('Zkušební Lhota');
  });

  test('místnost jde založit a upravit', async ({ page }) => {
    await page.goto('/admin/aktivity/mistnosti');
    await page.getByRole('button', { name: 'vytvořit další místnost' }).click();
    const radek = page.locator('tr[id^="lokace"]').last();
    const id = (await radek.getAttribute('id')).replace('lokace', '');

    await radek.getByRole('button', { name: 'uprav' }).click();
    await page.locator(`#edit${id} input[name="fields[nazev]"]`).fill('Sklep "U tří"');
    await page.locator(`#edit${id}`).getByRole('button', { name: 'ulož' }).click();

    await expect(page.locator(`#lokace${id}`)).toContainText('Sklep "U tří"');
  });

  test('formulář odeslaný bez referreru admin odmítne', async ({ page }) => {
    await page.goto('/admin/aktivity/mistnosti');
    const mistnosti = page.locator('tr[id^="lokace"]');
    const pocet = await mistnosti.count();
    await page.evaluate(() => {
      const meta = document.createElement('meta');
      meta.name = 'referrer';
      meta.content = 'no-referrer';
      document.head.append(meta);
    });

    const odeslano = page.waitForRequest((request) => request.method() === 'POST');
    await odesliFormular(page, 'aktivity/mistnosti', { novaMistnost: '1' });
    const hlavicky = await (await odeslano).allHeaders();

    expect(hlavicky.referer).toBeUndefined();
    expect(hlavicky.cookie).toBeTruthy();
    await page.goto('/admin/aktivity/mistnosti');
    await expect(mistnosti).toHaveCount(pocet);
  });

  test('smazání týmu se ptá s jeho přesným názvem', async ({ page }) => {
    await page.goto('/admin/aktivity/tymy');
    const smazat = page.getByRole('button', { name: 'Smazat tým' });
    const dotazy = [];
    let potvrdit = false;
    page.on('dialog', (dialog) => {
      dotazy.push(dialog.message());
      return potvrdit ? dialog.accept() : dialog.dismiss();
    });

    await smazat.click();
    await expect(smazat).toHaveCount(1);
    potvrdit = true;
    await Promise.all([page.waitForNavigation(), smazat.click()]);

    await expect(page.getByText('Žádné týmy na této aktivitě.')).toBeVisible();
    await expect(smazat).toHaveCount(0);
    const dotaz = 'Opravdu smazat tým #7101 (Tým "U nás" a \'jinde\')?';
    expect(dotazy).toEqual([dotaz, dotaz]);
  });

  test('quick report jde uložit a ohlásí to', async ({ page }) => {
    await page.goto('/admin/reporty/quick-reporty');
    await page.locator('.dbForm input[type="text"]').first().fill('E2E report');
    await page.locator('.dbForm textarea').fill('SELECT 1 AS jedna');

    await page.getByRole('button', { name: 'Uložit' }).click();

    await expect(page.getByText('Uloženo')).toBeVisible();
    await expect(page).toHaveURL(/id=\d+/);
  });
});

test('vypravěče admin na stránku bez práva nepustí', async ({ page }) => {
  await prihlasDoAdminu(page, VYPRAVEC);

  const odpoved = await page.goto('/admin/prava');

  expect(odpoved.status()).toBe(403);
  await expect(page.locator('button[name="posad"]')).toHaveCount(0);
});

test('vypravěč odemkne kontakty, zapíše prezenci a přidá účastníka', async ({ page }) => {
  await prihlasDoAdminu(page, VYPRAVEC);
  await page.goto('/admin/moje-aktivity');
  const radekZleho = page.locator(`#ucastnik-${ID_ZLEHO}-na-aktivite-7001`);
  await expect(radekZleho).toContainText('<img src=x onerror=');

  const kontakty = radekZleho.locator('a[href^="mailto:"], a[href^="tel:"]');
  await expect(radekZleho.locator('.kontakt-atrapa').first()).toBeVisible();
  await expect(kontakty).toHaveCount(0);

  await page.getByRole('button', { name: 'Zobrazit kontakty' }).first().click();
  await page.locator('#souhlasSPodminkamiKontaktu').check();
  await page.locator('#potvrditOdemceniKontaktu').click();
  await expect(radekZleho.locator('a[href="mailto:e2e-zly@example.invalid"]')).toBeVisible();

  const dorazil = radekZleho.locator('input.dorazil');
  const ulozeno = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('moje-aktivity'));
  await dorazil.check();
  expect((await ulozeno).ok()).toBe(true);

  await page.locator('.online-prezence .omnibox[data-id-aktivity="7001"]').pressSequentially('e2e-nahr');
  await page.locator('.ui-autocomplete li:visible').first().click();
  await expect(page.locator('#ucastnik-9005-na-aktivite-7001')).toBeVisible();

  await page.reload();
  await expect(radekZleho.locator('input.dorazil')).toBeChecked();
  await expect(page.locator('#ucastnik-9005-na-aktivite-7001')).toBeVisible();
  await ocekavejNeskodnyVypis(page);
});
