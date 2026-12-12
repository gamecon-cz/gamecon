import { useEffect, useState } from "preact/hooks";
import { GAMECON_KONSTANTY } from "../../../../env";
import { denAktivity } from "../../../../store/program/logic/aktivity";
import { programovýDenProČas } from "../../../../store/program/logic/url";
import { formátujDenVTýdnu, pražskéHodiny, pražskéMinuty, range } from "../../../../utils";

/** Hodiny sloupců tabulky programu, např. 8…23, 0…5 (program přes půlnoc). */
export const PROGRAM_ČASY =
  GAMECON_KONSTANTY.PROGRAM_ZACATEK < GAMECON_KONSTANTY.PROGRAM_KONEC
    ? range(GAMECON_KONSTANTY.PROGRAM_ZACATEK, GAMECON_KONSTANTY.PROGRAM_KONEC)
    : range(GAMECON_KONSTANTY.PROGRAM_ZACATEK, 24).concat(
      range(0, GAMECON_KONSTANTY.PROGRAM_KONEC)
    );

const NAČTENO = Date.now();

/**
 * Serverové „teď“ posunuté o čas, který uplynul od načtení stránky. Server
 * zná ročník zobrazený v prostředí (beta, preview), hodiny prohlížeče ne;
 * hodiny prohlížeče počítají jen to, kolik času od načtení uběhlo.
 */
export const serverovéTeď = (): number =>
  GAMECON_KONSTANTY.TED + (Date.now() - NAČTENO);

/** „Teď“ obnovované každých `intervalMs` a hned po návratu na kartu. */
export const useTeď = (intervalMs = 15_000): number => {
  const [teď, nastavTeď] = useState(serverovéTeď);

  useEffect(() => {
    const obnov = () => {
      nastavTeď(serverovéTeď());
    };
    const id = setInterval(obnov, intervalMs);
    document.addEventListener("visibilitychange", obnov);
    return () => {
      clearInterval(id);
      document.removeEventListener("visibilitychange", obnov);
    };
  }, [intervalMs]);

  return teď;
};

export type ČasVProgramu = {
  /** Klíč programového dne jako ve skupinách tabulky, např. „čtvrtek“. */
  denKlíč: string,
  /** Pořadí sloupce hodiny v tabulce včetně zlomku minut, např. 6.5 = 14:30 při začátku v 8. */
  sloupec: number,
  /** „14:05“ */
  text: string,
};

/**
 * Kde v tabulce programu leží okamžik `čas`: jen když spadá do některého dne
 * GameConu a do hodin, které tabulka ukazuje (mezi koncem a začátkem programu
 * ráno žádný sloupec není). Den se určuje stejně jako u aktivit (`denAktivity`),
 * takže noc patří ještě k předchozímu dni.
 */
export const časVProgramu = (
  čas: number,
  programČasy: number[] = PROGRAM_ČASY,
): ČasVProgramu | undefined => {
  if (!programovýDenProČas(čas)) return undefined;

  const datum = new Date(čas);
  const hodiny = pražskéHodiny(datum);
  const minuty = pražskéMinuty(datum);
  const index = programČasy.indexOf(hodiny);
  if (index === -1) return undefined;

  return {
    denKlíč: formátujDenVTýdnu(denAktivity(datum), true),
    sloupec: index + minuty / 60,
    text: `${hodiny}:${String(minuty).padStart(2, "0")}`,
  };
};

/**
 * Vodorovná poloha zlomkového sloupce. `hodinyX` jsou levé okraje sloupců hodin
 * a na konci ještě pravý okraj posledního (o jeden prvek víc než hodin).
 */
export const xSloupce = (hodinyX: number[], sloupec: number): number | undefined => {
  if (hodinyX.length < 2 || sloupec < 0) return undefined;
  const omezený = Math.min(sloupec, hodinyX.length - 1);
  const index = Math.min(Math.floor(omezený), hodinyX.length - 2);
  const zlomek = omezený - index;
  return hodinyX[index] + zlomek * (hodinyX[index + 1] - hodinyX[index]);
};
