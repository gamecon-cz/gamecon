import { describe, it, expect } from "vitest";
import { filtrujAktivity, FiltrAktivit, spočítejAktivityProŠtítky, vytvořMapováníTagů } from "./aktivity";
import { Aktivita } from "../slices/programDataSlice";
import { ApiTag } from "../../../api/program";

// Počty u štítků se počítají zkratkou (ročník a den jen jednou), musí ale vyjít stejně jako filtr celého programu
// s přidaným štítkem, který se dřív pouštěl pro každý štítek zvlášť.

const tagy: ApiTag[] = Array.from({ length: 12 }, (_, i) => ({
  id: i + 1, nazev: `štítek ${i + 1}`, nazevKategorie: `kategorie ${i % 3}`,
}));
const mapováníTagů = vytvořMapováníTagů(tagy);

const čtvrtek = Date.UTC(2026, 6, 16, 8);
const hodina = 3600_000;

const aktivity: Aktivita[] = Array.from({ length: 60 }, (_, i) => ({
  id: i + 1,
  nazev: i % 4 ? `Hra ${i}` : `Turnaj ${i}`,
  kratkyPopis: "",
  popis: "",
  vypraveci: [],
  casText: "",
  cenaZaklad: 0,
  // přes několik dnů a dva ročníky
  cas: { od: čtvrtek + (i % 20) * 5 * hodina - (i % 7 === 0 ? 365 * 24 * hodina : 0), do: čtvrtek + ((i % 20) * 5 + 2) * hodina },
  linie: `linie ${i % 4}`,
  stitkyId: [1 + (i % 12), 1 + ((i * 5) % 12)],
  obsazenost: { m: i % 3, f: 0, km: 0, kf: 0, ku: 2 },
  prihlasovatelna: i % 2 === 0,
  stavPrihlaseni: i % 9 === 0 ? "prihlasen" : null,
  interni: i % 11 === 0,
} as unknown as Aktivita));

const filtry: FiltrAktivit[] = [
  {},
  { ročník: 2026 },
  { ročník: 2026, výběr: { typ: "den", datum: new Date(čtvrtek + 24 * hodina) } },
  { ročník: 2026, výběr: { typ: "můj" } },
  { ročník: 2026, filtrTagy: [1] },
  { ročník: 2026, filtrTagy: [1, 2, 4] },
  { ročník: 2026, filtrLinie: ["linie 1", "linie 2"], filtrVolné: true },
  { ročník: 2026, filtrPřihlašovatelné: true, filtrStavAktivit: ["volno", "prihlasen"] },
  { ročník: 2026, filtrInterni: true },
  { ročník: 2026, filtrText: "turnaj" },
  { ročník: 2026, filtrText: "*", filtrTagy: [3] },
  { ročník: 2026, výběr: { typ: "den", datum: new Date(čtvrtek) }, filtrText: "id=3|id=50", filtrTagy: [5] },
];

describe("spočítejAktivityProŠtítky", () => {
  for (const filtr of filtry) {
    it(`vyjde stejně jako filtr s přidaným štítkem: ${JSON.stringify(filtr)}`, () => {
      const očekávané = new Map(tagy.map(tag => [
        tag.id,
        filtrujAktivity(aktivity, { ...filtr, filtrTagy: (filtr.filtrTagy ?? []).concat([tag.id]) }, mapováníTagů).length,
      ]));

      expect(spočítejAktivityProŠtítky(aktivity, filtr, tagy, mapováníTagů)).toEqual(očekávané);
    });
  }
});
