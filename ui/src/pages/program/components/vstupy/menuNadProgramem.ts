import type { CSSObjectWithLabel } from "react-select";

/**
 * Nabídka výběru ve filtrech sahá přes legendu do horní části tabulky programu. Výchozí
 * z-index nabídky react-select je 1, takže by ji překryla lepkavá lišta s hodinami (6),
 * šipky posuvu (5), nadpis dne (4), sloupec linií (3) i čára aktuálního času (2),
 * viz ProgramOrientace.less. Pod modálními okny (21) a panelem v adminu (20) zůstává.
 */
export const menuNadProgramem = (base: CSSObjectWithLabel): CSSObjectWithLabel => ({
  ...base,
  zIndex: 7,
});
