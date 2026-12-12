import { describe, expect, it } from "vitest";
import { časVProgramu, PROGRAM_ČASY, xSloupce } from "./aktuálníČas";

// Výchozí konstanty z env.ts: GameCon 2022 od středy 20. 7. do neděle 24. 7.,
// program od 8 do 6 ráno (sloupce 8…23, 0…5). Letní čas = UTC+2.
const praha = (den: number, hodiny: number, minuty = 0) =>
  Date.UTC(2022, 6, den, hodiny - 2, minuty);

describe("časVProgramu", () => {
  it("odpoledne ve čtvrtek leží ve čtvrtku ve sloupci podle hodin a minut", () => {
    expect(časVProgramu(praha(21, 14, 30))).toEqual({
      denKlíč: "čtvrtek",
      sloupec: 6.5,
      text: "14:30",
    });
  });

  it("noc po půlnoci patří ještě k předchozímu dni, jako aktivity", () => {
    const čas = časVProgramu(praha(22, 1, 15));
    expect(čas?.denKlíč).toBe("čtvrtek");
    expect(čas?.sloupec).toBe(PROGRAM_ČASY.indexOf(1) + 0.25);
    expect(čas?.text).toBe("1:15");
  });

  it("ráno mezi koncem a začátkem programu tabulka sloupec nemá", () => {
    expect(časVProgramu(praha(21, 6, 30))).toBeUndefined();
    expect(časVProgramu(praha(21, 7, 59))).toBeUndefined();
  });

  it("hranice sloupců: 5:59 ještě poslední sloupec, 6:00 už nic, 8:00 první sloupec", () => {
    expect(časVProgramu(praha(22, 5, 59))?.sloupec).toBe(PROGRAM_ČASY.length - 1 + 59 / 60);
    expect(časVProgramu(praha(22, 6, 0))).toBeUndefined();
    expect(časVProgramu(praha(21, 8, 0))?.sloupec).toBe(0);
  });

  it("minuty mají v textu dvě číslice", () => {
    expect(časVProgramu(praha(22, 0, 5))?.text).toBe("0:05");
  });

  it("noc po posledním dni patří ještě k neděli", () => {
    expect(časVProgramu(praha(25, 2))?.denKlíč).toBe("neděle");
  });

  it("program bez přesahu přes půlnoc (začátek před koncem)", () => {
    const programČasy = [8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23];
    expect(časVProgramu(praha(21, 23, 30), programČasy)?.sloupec).toBe(15.5);
    expect(časVProgramu(praha(22, 1), programČasy)).toBeUndefined();
  });

  it("mimo dny GameConu čas v programu neleží", () => {
    expect(časVProgramu(praha(19, 14))).toBeUndefined();
    expect(časVProgramu(Date.UTC(2022, 7, 1, 12))).toBeUndefined();
  });
});

describe("xSloupce", () => {
  const hodinyX = [100, 200, 310];

  it("interpoluje mezi okraji sloupců", () => {
    expect(xSloupce(hodinyX, 0)).toBe(100);
    expect(xSloupce(hodinyX, 0.5)).toBe(150);
    expect(xSloupce(hodinyX, 1.5)).toBe(255);
  });

  it("konec posledního sloupce je pravý okraj tabulky hodin", () => {
    expect(xSloupce(hodinyX, 2)).toBe(310);
  });

  it("za posledním sloupcem zůstane na pravém okraji", () => {
    expect(xSloupce(hodinyX, 2.5)).toBe(310);
  });

  it("bez změřených sloupců polohu nevrátí", () => {
    expect(xSloupce([], 1)).toBeUndefined();
    expect(xSloupce([100], 0)).toBeUndefined();
  });
});
