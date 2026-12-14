import { ApiTag, AktivitaStav, jeNeúčast } from "../../../api/program";
import { Pohlavi } from "../../../api/přihlášenýUživatel";
import { GAMECON_KONSTANTY } from "../../../env";
import { jePlnoZObsazenost, volnoTypZObsazenost } from "../../../utils";
import { pražskéHodiny, pražskéMinuty, pražskýDenVTýdnu } from "../../../utils/czech-time";
import { Jazyk } from "../../../i18n";
import { zkratkaDne } from "../../../i18n/program";
import { JazykFiltru, jazykAktivity, jazykyFiltruAktivity } from "../../../utils/jazykAktivity";
import type { ProgramURLStav } from "./url";
// Pozor musí být defaultní import!
import FlexSearch from "flexsearch";
import { Aktivita } from "../slices/programDataSlice";

export type FiltrProgramTabulkaVýběr =
  | {
    typ: "můj";
  }
  | {
    typ: "den";
    datum: Date;
  }
  | {
    typ: "všechny_dny";
  };

export type MapováníTagů = {
  /** Klíč je id (ApiTag.id) hodnota je kategorie tagu (ApiTag.nazevKategorie) */
  idDoKategorie: {
    [tagId: string]: string
  },
}

export const vytvořMapováníTagů = (tagy: ApiTag[]): MapováníTagů => {
  const idDoKategorie = Object.fromEntries(tagy.map(x => [x.id, x.nazevKategorie]));
  return {
    idDoKategorie,
  };
};

export type FiltrAktivit = Partial<{
  ročník: number,
  výběr: FiltrProgramTabulkaVýběr,
  filtrPřihlašovatelné: boolean,
  /** zbývá místo, i mimo registraci a v minulých ročnících (co se nezaplnilo), viz máVolnéMísto() */
  filtrVolné: boolean,
  filtrLinie: string[],
  filtrTagy: number[],
  filtrJazyk: JazykFiltru[],
  filtrStavAktivit: AktivitaStav[],
  filtrText: string,
  filtrInterni: boolean,
}>;

/**
 * Z URL stavu programu jen pole, podle kterých se filtruje. Každý filtr z URL (`filtr…`) sem patří, jinak ho program
 * ukáže ve výběru i v adrese, ale nefiltruje podle něj (hlídá test).
 */
export const filtrZUrlStavu = (urlStav: ProgramURLStav): FiltrAktivit => ({
  ročník: urlStav.ročník,
  výběr: urlStav.výběr,
  filtrPřihlašovatelné: urlStav.filtrPřihlašovatelné,
  filtrVolné: urlStav.filtrVolné,
  filtrLinie: urlStav.filtrLinie,
  filtrTagy: urlStav.filtrTagy,
  filtrJazyk: urlStav.filtrJazyk,
  filtrStavAktivit: urlStav.filtrStavAktivit,
  filtrText: urlStav.filtrText,
  // URL stav používá klíč `zobrazInterni` (přepínač „Interní"), ale filtr
  // (filtrujAktivity) čte `filtrInterni`. Bez tohoto přemostění by
  // `filtrInterni` bylo vždy undefined → interní (nepublikované technické/
  // brigádnické) aktivity by se skrývaly pro všechny a tlačítko „Interní"
  // by nedělalo nic.
  filtrInterni: urlStav.zobrazInterni,
});

export const aktivitaStatusZAktivity = (
  aktivita: Aktivita,
  pohlavi?: Pohlavi | undefined
): AktivitaStav => {
  if (jeNeúčast(aktivita.stavPrihlaseni)) {
    return "neucast";
  }
  if (
    aktivita.stavPrihlaseni !== null &&
    aktivita.stavPrihlaseni !== "sledujici"
  ) {
    return "prihlasen";
  }
  if (aktivita.vedu) {
    return "organizator";
  }
  if (aktivita.stavPrihlaseni === "sledujici") {
    return "sledujici";
  }
  if (aktivita.vdalsiVlne) {
    return "vDalsiVlne";
  }
  if (aktivita.vBudoucnu) {
    return "vBudoucnu";
  }

  if (aktivita.obsazenost && jePlnoZObsazenost(aktivita.obsazenost, pohlavi)) {
    return "plno";
  }
  return "volno";
};

/**
 * Na aktivitě zbývá místo. Kam se dá přihlásit, tam se přihlášenému počítají jen místa pro jeho pohlaví, jinde (mimo
 * registraci, proběhlá, minulý ročník) jakékoli volné místo bez ohledu na to, kdo se dívá, ať jde zjistit, co se
 * nezaplnilo. Stejně jako „Jen volná místa“ na stránce linie (web/moduly/aktivity.php).
 */
export const máVolnéMísto = (aktivita: Aktivita, pohlavi: Pohlavi | undefined): boolean => {
  if (!aktivita.obsazenost) return true;
  const místaProPohlaví = pohlavi && aktivita.prihlasovatelna && !aktivita.probehnuta;
  return místaProPohlaví
    ? !jePlnoZObsazenost(aktivita.obsazenost, pohlavi)
    : volnoTypZObsazenost(aktivita.obsazenost) !== "x";
};

export const denAktivity = (časAktivity: Date | number | Aktivita): Date => {
  let časAktivityDate: Date;
  if (časAktivity instanceof Date) {
    časAktivityDate = časAktivity;
  } else if (typeof časAktivity === "number") {
    časAktivityDate = new Date(časAktivity);
  } else {
    časAktivityDate = new Date(časAktivity.cas.od);
  }

  return (pražskéHodiny(časAktivityDate) + 1) >= GAMECON_KONSTANTY.PROGRAM_ZACATEK
    ? časAktivityDate
    : new Date(časAktivityDate.getTime() - 24 * 60 * 60 * 1_000);
};

/**
 * „pá 10:00–13:30“: programový den (denAktivity()) v jazyce stránky a čas aktivity. Den i čas jsou pražské,
 * ne ze zóny prohlížeče: GameCon je v Praze a návštěvník odjinud by jinak viděl posunuté časy.
 */
export const denČasAktivityText = (aktivita: Pick<Aktivita, "cas">, jazyk?: Jazyk): string => {
  const časOd = new Date(aktivita.cas.od);
  const časDo = new Date(aktivita.cas.do);
  // jednociferná hodina se zarovnává nezlomitelnou mezerou
  const formátujČas = (čas: Date) =>
    `${pražskéHodiny(čas).toString().padStart(2, "\u00a0")}:${pražskéMinuty(čas).toString().padStart(2, "0")}`;

  return `${zkratkaDne(denAktivity(časOd), jazyk)} ${formátujČas(časOd)}–${formátujČas(časDo)}`;
};

const ziskejIdZTextovéhoFiltru = (text: string): number | undefined => {
  const idFiltrText = RegExp(/id=([0-9]*)/).exec(text)?.[1];
  if (!idFiltrText) return;
  return +idFiltrText;
};

const flexDocument = new FlexSearch.Document<Aktivita, true>({
  language: "cs",
  tokenize: "forward",
  preset: "performance",
  document: {
    id: "id",
    store: true,
    index: [
      // zanořené vlasnosti se přidávají neco:vlastnost
      "nazev",
      "kratkyPopis",
      "popis",
      "vypraveci[]",
      //"stitky[]",
      "cenaZaklad",
      "casText",
      //"linie",
    ],
  }
});

const zaindexovanéIdAktivit = new Set<number>();
const zaindexujFullText = (aktivita: Aktivita) => {
  if (zaindexovanéIdAktivit.has(aktivita.id)) return;
  flexDocument.add(aktivita);
  zaindexovanéIdAktivit.add(aktivita.id);
};


/**
 * @param pohlavi přihlášeného: legenda (Otevřené / Plno) mu počítá jen místa pro jeho pohlaví jako obarvení buňky,
 *   Volná místa jen tam, kam se dá přihlásit
 */
export const filtrujAktivity = (
  aktivity: Aktivita[], filtr: FiltrAktivit, mapováníTagů: MapováníTagů, pohlavi?: Pohlavi,
) => {
  const {
    filtrLinie, filtrPřihlašovatelné, filtrVolné, filtrTagy: filtrTagyId, filtrJazyk, výběr, filtrStavAktivit, filtrText,
    filtrInterni,
  } = filtr;

  const textovéFiltry: string[] = [];
  const idFiltry: number[] = [];
  for (const textovýFiltr of (filtrText?.split("|") ?? [])) {
    const idFiltr = ziskejIdZTextovéhoFiltru(textovýFiltr);
    if (idFiltr === undefined) {
      textovéFiltry.push(textovýFiltr);
    } else {
      idFiltry.push(idFiltr);
    }
  }

  const aktivityPodleId = idFiltry
    .map(idAktivity=>aktivity.find(x=>x.id === idAktivity))
    .filter(x => x !== undefined)
    ?? []
    ;

  let aktivityFiltrované = aktivity;

  // Ročník se tu nefiltruje: aktivity ročníku vybírá už volající (useAktivity(ročník), soubor programu
  // je po ročnících). Podle kalendářního roku začátku to nejde, aktivita ročníku může mít datum z jiného
  // roku (ročník už je překlopený, ale termín GameConu v nastavení ještě ne) a z programu by zmizela.

  if (výběr?.typ === "můj") {
    aktivityFiltrované = aktivityFiltrované
      .filter((aktivita) => aktivita?.stavPrihlaseni !== null || aktivita?.vedu);
  } else if (výběr?.typ === "den") {
    aktivityFiltrované = aktivityFiltrované
      .filter((aktivita) =>
        pražskýDenVTýdnu(denAktivity(new Date(aktivita.cas.od))) === pražskýDenVTýdnu(výběr.datum));
  }
  // Pro "všechny_dny" se nefiltruje dle dne

  if (textovéFiltry?.some(x=>x==="*"))
    return aktivityFiltrované;

  if (filtrLinie)
    aktivityFiltrované = aktivityFiltrované.filter((aktivita) =>
      filtrLinie.some((x) => x === aktivita.linie)
    );

  if (filtrTagyId) {
    const tagyIdPodleKategorie: { [kategorie: string]: number[] } = {};
    for (const tagId of filtrTagyId) {
      const kategorieTagu = mapováníTagů.idDoKategorie[tagId] ?? "";
      if (!kategorieTagu) {
        console.error(`nenalezena kategorie pro tag id: ${tagId}`);
      }
      const kategorie = tagyIdPodleKategorie[kategorieTagu] = tagyIdPodleKategorie[kategorieTagu] ?? [];
      kategorie.push(tagId);
    }

    const tagyIdPodleKategorieValues = Object.values(tagyIdPodleKategorie);
    aktivityFiltrované = aktivityFiltrované
      .filter((aktivita) =>
        // aktivita splňuje podmínku alespoň jednoho tagu z každé kategorie
        tagyIdPodleKategorieValues.every(tagyIdZKategorie =>
          tagyIdZKategorie.some(tagIdZKategorie =>
            (aktivita.stitkyId ?? [])
              .some(tagId => tagId === tagIdZKategorie))
        )
      );
  }

  if (filtrJazyk?.length)
    aktivityFiltrované = aktivityFiltrované.filter((aktivita) =>
      jazykyFiltruAktivity(jazykAktivity(aktivita))
        .some((jazyk) => filtrJazyk.includes(jazyk))
    );

  // TODO: přihlašovatelnost aktivity dle pohlaví přidat tooltip na tlačítko
  if (filtrStavAktivit)
    aktivityFiltrované = aktivityFiltrované.filter((aktivita) =>
      filtrStavAktivit.some((x) => aktivitaStatusZAktivity(aktivita, pohlavi) === x)
    );

  if (filtrPřihlašovatelné)
    aktivityFiltrované = aktivityFiltrované.filter(
      (aktivita) => aktivita.prihlasovatelna && !aktivita.probehnuta
    );

  // na přihlašovatelnosti nezáleží, ať jde i po GC zjistit, co se nezaplnilo; s „Přihlašovatelné“ jen to, kam se dá jít
  if (filtrVolné)
    aktivityFiltrované = aktivityFiltrované.filter((aktivita) => máVolnéMísto(aktivita, pohlavi));

  if (!filtrInterni)
    aktivityFiltrované = aktivityFiltrované.filter(
      // Bez zapnutého filtru „Interní" schováme interní (nepublikované technické/
      // brigádnické) aktivity, ke kterým účastník nemá vztah – ty jsou jen
      // clutter. Aktivitu, na kterou už přihlášený je, nebo kterou vede (vedu),
      // ponecháme (jinak by po posazení účastníka zmizela z programu i z „můj
      // program", a stejně tak by z „můj program" zmizela org jeho neveřejná
      // technická/brigádnická aktivita – „můj program" ji přitom vč. vedu bere).
      (aktivita) => !aktivita.interni || !!aktivita.stavPrihlaseni || !!aktivita.vedu
    );

  // TODO: filtrovat podle všech podmínek oddělených | ne jen podle první
  const prvníTextovýFiltr = textovéFiltry?.[0];
  if (prvníTextovýFiltr) {
    for (const aktivita of aktivityFiltrované) {
      zaindexujFullText(aktivita);
    }

    const výsledek = flexDocument.search(prvníTextovýFiltr, {
      limit: 1000,
    });


    const idčka = new Set(výsledek.flatMap(x => x.result) as number[]);

    aktivityFiltrované = aktivityFiltrované.filter(aktivita=>idčka.has(aktivita.id));
  }

  const chybějícíAktivityPodleId = aktivityPodleId.filter(aktivitaPodleId => !aktivityFiltrované.some(aktivita=>aktivita.id === aktivitaPodleId.id));
  aktivityFiltrované = aktivityFiltrované.concat(chybějícíAktivityPodleId);

  return aktivityFiltrované;
};

/**
 * Kolik aktivit by filtr vrátil, kdyby se do něj přidal štítek, podle id štítku (počty v nabídce filtru štítků).
 *
 * Stejné jako `filtrujAktivity(aktivity, {...filtr, filtrTagy: [...filtr.filtrTagy, štítek]})` pro každý štítek, jen
 * rychlejší: štítků jsou stovky a filtr ročníku a dne převádí čas každé aktivity do pražského pásma (Intl), takže
 * filtrovat pro každý štítek celý program trvalo kolem půl sekundy. Ročník, den a ostatní filtry jsou pro všechny
 * štítky stejné, projdou se proto jednou a pro každý štítek se zbylé aktivity už jen proženou filtrem bez ročníku
 * a dne. Počet vyjde stejně i s aktivitami přidanými přes `id=` (jsou v předfiltrovaných, druhý průchod je znovu
 * přidá jen jednou) a s hledáním „*“ (oba průchody vrátí aktivity ročníku a dne bez ohledu na štítky).
 */
export const spočítejAktivityProŠtítky = (
  aktivity: Aktivita[], filtr: FiltrAktivit, tagy: ApiTag[], mapováníTagů: MapováníTagů, pohlavi?: Pohlavi,
): Map<number, number> => {
  const bezŠtítků = filtrujAktivity(aktivity, { ...filtr, filtrTagy: undefined }, mapováníTagů, pohlavi);
  const filtrBezRočníkuADne: FiltrAktivit = { ...filtr, ročník: undefined, výběr: undefined };

  return new Map(tagy.map(tag => [
    tag.id,
    filtrujAktivity(bezŠtítků, {
      ...filtrBezRočníkuADne,
      filtrTagy: (filtr.filtrTagy ?? []).concat([tag.id]),
    }, mapováníTagů, pohlavi).length,
  ]));
};
