import { afterEach, describe, expect, it } from "vitest";
import { urlPřepnutíJazyka, zapniPřepínačJazykaPodleAdresy } from "./prepinacJazyka";

const adresa = (url: string) => new URL(url);

describe("urlPřepnutíJazyka", () => {
  it("z češtiny do angličtiny nechá den programu i filtry", () => {
    expect(urlPřepnutíJazyka(
      adresa("https://gamecon.cz/program/patek?linie=RPG&jazykAktivity=en%2Cnezavisla"),
      "https://gamecon.cz/",
      "https://gamecon.cz/en/",
      "en",
    )).toBe("https://gamecon.cz/en/program/patek?linie=RPG&jazykAktivity=en%2Cnezavisla&jazyk=en");
  });

  it("z angličtiny do češtiny odebere jen prefix jazyka", () => {
    expect(urlPřepnutíJazyka(
      adresa("https://gamecon.cz/en/program/sobota?stitky=Fantasy"),
      "https://gamecon.cz/en/",
      "https://gamecon.cz/",
      "cs",
    )).toBe("https://gamecon.cz/program/sobota?stitky=Fantasy&jazyk=cs");
  });

  it("počítá s kořenem webu, který není / (lokálně /web/)", () => {
    expect(urlPřepnutíJazyka(
      adresa("http://localhost:8090/web/en/prednasky/archiv?rok=2024"),
      "http://localhost:8090/web/en/",
      "http://localhost:8090/web/",
      "cs",
    )).toBe("http://localhost:8090/web/prednasky/archiv?rok=2024&jazyk=cs");
    // česká cesta, která jen začíná jako prefix jazyka, není anglická stránka
    expect(urlPřepnutíJazyka(
      adresa("http://localhost:8090/web/energie"),
      "http://localhost:8090/web/",
      "http://localhost:8090/web/en/",
      "en",
    )).toBe("http://localhost:8090/web/en/energie?jazyk=en");
  });

  it("starou volbu jazyka v adrese nahradí novou", () => {
    expect(urlPřepnutíJazyka(
      adresa("https://gamecon.cz/en/program?jazyk=en&linie=Larpy&jazyk%5B%5D=x"),
      "https://gamecon.cz/en/",
      "https://gamecon.cz/",
      "cs",
    )).toBe("https://gamecon.cz/program?linie=Larpy&jazyk=cs");
  });

  it("nechá kotvu a zakódovanou cestu", () => {
    expect(urlPřepnutíJazyka(
      adresa("https://gamecon.cz/p%C5%99edn%C3%A1%C5%A1ky#filtr"),
      "https://gamecon.cz/",
      "https://gamecon.cz/en/",
      "en",
    )).toBe("https://gamecon.cz/en/p%C5%99edn%C3%A1%C5%A1ky?jazyk=en#filtr");
  });

  it("adresu mimo kořen stránky nepřepisuje, platí odkaz ze serveru", () => {
    expect(urlPřepnutíJazyka(adresa("https://gamecon.cz/en"), "https://gamecon.cz/en/", "https://gamecon.cz/", "cs"))
      .toBeUndefined();
    expect(urlPřepnutíJazyka(adresa("https://jinde.example/en/program"), "https://gamecon.cz/en/", "https://gamecon.cz/", "cs"))
      .toBeUndefined();
    expect(urlPřepnutíJazyka(adresa("https://gamecon.cz/program"), "", "", "en")).toBeUndefined();
  });
});

describe("zapniPřepínačJazykaPodleAdresy", () => {
  afterEach(() => {
    document.body.innerHTML = "";
    window.history.replaceState(null, "", "/");
  });

  it("odkaz přepínače před použitím vede na adresu, kterou mezitím nastavil Preact", () => {
    const kořen = window.location.origin + "/";
    document.body.innerHTML = `<a id="jazyk" href="${kořen}en/program?jazyk=en" hreflang="en"`
      + ` data-koren-stranky="${kořen}" data-koren-jazyka="${kořen}en/">English</a><a id="jiny" href="${kořen}blog">Blog</a>`;
    zapniPřepínačJazykaPodleAdresy();
    window.history.pushState(null, "", "/program/sobota?linie=RPG");

    const odkaz = document.getElementById("jazyk") as HTMLAnchorElement;
    odkaz.dispatchEvent(new Event("pointerdown", { bubbles: true }));
    expect(odkaz.href).toBe(`${kořen}en/program/sobota?linie=RPG&jazyk=en`);

    // jiné odkazy nechává být
    const jiný = document.getElementById("jiny") as HTMLAnchorElement;
    jiný.dispatchEvent(new Event("pointerdown", { bubbles: true }));
    expect(jiný.href).toBe(`${kořen}blog`);
  });
});
