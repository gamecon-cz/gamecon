/**
 * Přepínač jazyka v patičce (blok `index.paticka.jazyk` v index.xtpl, Gamecon\Web\PrepinacJazyka) je odkaz,
 * který server složil z adresy, na které stránku vykreslil. Preact ale adresu mění bez načtení stránky
 * (den a filtry programu, filtr linie a archivu přednášek), odkaz by tak vedl na výchozí pohled.
 * Před použitím ho proto přepíšeme podle adresy, která je v prohlížeči právě teď.
 * Bez JS zůstává odkaz ze serveru.
 */

/** parametr volby jazyka, viz JazykPozadavku::PARAMETR_PREPNUTI */
const PARAMETR_PŘEPNUTÍ = "jazyk";

type Adresa = Pick<Location, "origin" | "pathname" | "search" | "hash">;

/**
 * Adresa téže stránky v jiném jazyce: stejná cesta pod kořenem cílového jazyka, stejný dotaz a `?jazyk=`,
 * aby se volba uložila (protějšek JazykPozadavku::urlPrepnuti()). Jazyky se liší jen prefixem cesty za
 * kořenem webu, který lokálně není `/` (`/web/`), kořeny proto posílá server.
 *
 * @param kořenStránky adresa kořene webu v jazyce stránky (`https://gamecon.cz/en/`)
 * @param kořenCíle adresa kořene webu v cílovém jazyce (`https://gamecon.cz/`)
 * @returns undefined, když adresa pod kořenem stránky neleží; odkaz ze serveru se pak nechává
 */
export const urlPřepnutíJazyka = (
  adresa: Adresa,
  kořenStránky: string,
  kořenCíle: string,
  jazyk: string,
): string | undefined => {
  let kořen: URL;
  let cíl: URL;
  try {
    kořen = new URL(kořenStránky);
    cíl = new URL(kořenCíle);
  } catch {
    return undefined;
  }
  if (adresa.origin !== kořen.origin || !adresa.pathname.startsWith(kořen.pathname)) {
    return undefined;
  }
  const dotaz = new URLSearchParams();
  new URLSearchParams(adresa.search).forEach((hodnota, název) => {
    // i `jazyk[]=…`, PHP ho čte jako tentýž parametr
    if (název !== PARAMETR_PŘEPNUTÍ && !název.startsWith(PARAMETR_PŘEPNUTÍ + "[")) {
      dotaz.append(název, hodnota);
    }
  });
  dotaz.append(PARAMETR_PŘEPNUTÍ, jazyk);

  return cíl.origin + cíl.pathname + adresa.pathname.slice(kořen.pathname.length) + "?" + dotaz.toString() + adresa.hash;
};

const aktualizujOdkaz = (událost: Event): void => {
  const odkaz = událost.target instanceof Element
    ? událost.target.closest<HTMLAnchorElement>("a[data-koren-stranky][data-koren-jazyka]")
    : null;
  if (!odkaz) return;
  const url = urlPřepnutíJazyka(
    window.location,
    odkaz.dataset.korenStranky ?? "",
    odkaz.dataset.korenJazyka ?? "",
    odkaz.hreflang,
  );
  if (url !== undefined) {
    odkaz.href = url;
  }
};

/**
 * Odkaz se přepíše těsně před použitím: stisk myši nebo prstu (i prostřední tlačítko a nabídka „otevřít
 * v novém panelu“), fokus z klávesnice a pro jistotu samotné kliknutí. Posluchače jsou na dokumentu,
 * patička je v HTML až za skriptem.
 */
export const zapniPřepínačJazykaPodleAdresy = (): void => {
  for (const typ of ["pointerdown", "focusin", "click"]) {
    document.addEventListener(typ, aktualizujOdkaz, true);
  }
};
