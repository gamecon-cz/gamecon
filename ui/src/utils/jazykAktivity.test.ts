import { describe, expect, it } from "vitest";
import { jazykyFiltruZUrl, krátkýŠtítekJazyka, názevJazykaVNáhledu } from "./jazykAktivity";

describe("krátkýŠtítekJazyka", () => {
  it("na české stránce označí jen aktivity, které nejsou jen česky", () => {
    expect(krátkýŠtítekJazyka("cs", "cs")).toBeUndefined();
    expect(krátkýŠtítekJazyka("en", "cs")).toBe("EN");
    expect(krátkýŠtítekJazyka("cs-en", "cs")).toBe("CZ/EN");
    expect(krátkýŠtítekJazyka("nezavisla", "cs")).toBeUndefined();
  });

  it("na anglické stránce označí i českou, aby se nepletla s jazykově nezávislou", () => {
    expect(krátkýŠtítekJazyka("cs", "en")).toBe("CZ");
    expect(krátkýŠtítekJazyka("en", "en")).toBe("EN");
    expect(krátkýŠtítekJazyka("cs-en", "en")).toBe("CZ/EN");
    expect(krátkýŠtítekJazyka("nezavisla", "en")).toBeUndefined();
  });
});

describe("názevJazykaVNáhledu", () => {
  it("na české stránce českou aktivitu neoznačí, stejně jako buňka programu", () => {
    expect(názevJazykaVNáhledu("cs", "cs")).toBeUndefined();
    expect(názevJazykaVNáhledu("en", "cs")).toBe("anglicky");
    expect(názevJazykaVNáhledu("cs-en", "cs")).toBe("česky i anglicky");
    expect(názevJazykaVNáhledu("nezavisla", "cs")).toBe("jazykově nezávislá");
  });

  it("na anglické stránce označí i českou, stejně jako buňka programu štítkem CZ", () => {
    expect(názevJazykaVNáhledu("cs", "en")).toBe("in Czech");
    expect(názevJazykaVNáhledu("en", "en")).toBe("in English");
    expect(názevJazykaVNáhledu("cs-en", "en")).toBe("in Czech and English");
    expect(názevJazykaVNáhledu("nezavisla", "en")).toBe("language-independent");
  });

  it("česká aktivita má štítek v náhledu právě tehdy, když ho má v buňce", () => {
    for (const jazykStránky of ["cs", "en"] as const) {
      expect(názevJazykaVNáhledu("cs", jazykStránky) !== undefined)
        .toBe(krátkýŠtítekJazyka("cs", jazykStránky) !== undefined);
    }
  });
});

describe("jazykyFiltruZUrl", () => {
  it("vezme pole známých jazyků", () => {
    expect(jazykyFiltruZUrl(["en", "nezavisla"])).toEqual(["en", "nezavisla"]);
  });

  it("neznámé jazyky vynechá", () => {
    expect(jazykyFiltruZUrl(["cs-en", "en", "xx", 1, null])).toEqual(["en"]);
  });

  it("bez známého jazyka nefiltruje", () => {
    expect(jazykyFiltruZUrl([])).toBeUndefined();
    expect(jazykyFiltruZUrl(["cs-en"])).toBeUndefined();
  });

  it("hodnotu, která není pole, nevezme", () => {
    expect(jazykyFiltruZUrl("en")).toBeUndefined();
    expect(jazykyFiltruZUrl({ 0: "en" })).toBeUndefined();
    expect(jazykyFiltruZUrl(null)).toBeUndefined();
    expect(jazykyFiltruZUrl(1)).toBeUndefined();
  });
});
