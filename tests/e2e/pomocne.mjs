import { expect, test as zaklad } from '@playwright/test';

export { expect };

// účty a heslo zakládá priprav-db.php
export const HESLO = 'E2e-heslo-123';
export const SPRAVCE = 'e2e-spravce';
export const VYPRAVEC = 'e2e-vypravec';
export const UCASTNIK = 'e2e-ucastnik';
export const EMAIL_UCASTNIKA = 'e2e-ucastnik@example.invalid';
export const ID_UCASTNIKA = 9003;
export const ID_ZLEHO = 9004;

/** Každá stránka testu padá na chybě v JavaScriptu a nesmí se dostat mimo testovaný web. */
export const test = zaklad.extend({
  context: async ({ context }, use) => {
    const chyby = [];
    context.on('weberror', (webError) => chyby.push(webError.error().message));
    await context.route((url) => url.hostname !== 'localhost', (route) => route.abort());
    // vývojářský panel s dotazy překrývá spodek stránky a krade kliknutí, na ostré není
    await context.addInitScript(() => document.addEventListener('DOMContentLoaded', () => {
      const styl = document.createElement('style');
      styl.textContent = '.profilInfo { display: none !important; }';
      document.head.append(styl);
    }));
    await use(context);
    expect(chyby, 'chyby v JavaScriptu').toEqual([]);
  },
});

export async function prihlasDoAdminu(page, login, heslo = HESLO) {
  await page.goto('/admin/?req=');
  await page.fill('input[name="loginNAdm"]', login);
  await page.fill('input[name="hesloNAdm"]', heslo);
  await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Přihlásit', exact: true }).click()]);
}

/** Odešle formulář ze stránky, na které prohlížeč právě je, takže s ní jako referrerem. */
export async function odesliFormular(page, adresa, pole) {
  await Promise.all([
    page.waitForNavigation(),
    page.evaluate(([cil, hodnoty]) => {
      const formular = document.createElement('form');
      formular.method = 'post';
      formular.action = cil;
      for (const [jmeno, hodnota] of Object.entries(hodnoty)) {
        const pole = document.createElement('input');
        pole.name = jmeno;
        pole.value = hodnota;
        formular.append(pole);
      }
      document.body.append(formular);
      formular.submit();
    }, [adresa, pole]),
  ]);
}

export async function vyberUzivatele(page, idUzivatele) {
  await page.goto('/admin/uzivatel');
  await odesliFormular(page, 'uzivatel', { vybratUzivateleProPraci: '1', id: String(idUzivatele) });
}
