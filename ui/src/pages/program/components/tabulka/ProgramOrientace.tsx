import { FunctionComponent, RefObject } from "preact";
import { createPortal } from "preact/compat";
import { useEffect, useLayoutEffect, useRef, useState } from "preact/hooks";
import { PROGRAM_ČASY, useTeď, časVProgramu, xSloupce } from "./aktuálníČas";

import "./ProgramOrientace.less";

/**
 * Orientace ve velké tabulce programu:
 *  - lepkavá hlavička s hodinami, která zůstane nahoře, i když tabulka odjede,
 *    a nejlevější viditelná hodina se přichytí k okraji (víš, kolik je hodin),
 *  - v hlavičce linie (nebo den a linie), ve které právě jsi,
 *  - čára aktuálního času přes řádky dne, který právě běží, se šrafou za tím,
 *    co už uběhlo, a štítek s časem v hlavičce, kterým se k ní posuneš.
 *
 * Tabulka je ve vodorovně posuvné oblasti (.programPosuv_obal), uvnitř které
 * by se nic nepřilepilo ke svislému posuvu stránky. Hlavička proto stojí vedle
 * posuvné oblasti a vodorovný posun kopíruje přes transform; polohy hodin
 * a řádků se měří z tabulky.
 */

type Řádek = { top: number, bottom: number, den: string, skupina: string };

type Rozměry = {
  /** Levé okraje sloupců hodin a na konci pravý okraj posledního, vůči obsahu posuvné oblasti. */
  hodinyX: number[],
  /** Pravý okraj lepkavého sloupce s liniemi. */
  sloupecLinie: number,
  /** Výška řádku s hodinami. */
  výškaHlavičky: number,
  /** Řádky aktivit vůči hornímu okraji posuvné oblasti. */
  řádky: Řádek[],
  /** Výběr, při kterém se měřilo (rozměry z předchozího dne nesmí ukázat čáru v novém). */
  klíčVýběru: string,
};

/** Pod touto šířkou sloupce linií se název linie do rohu nevejde a jde pod hodiny. */
const ŠIROKÝ_SLOUPEC_LINIE = 100;

const zaokrouhli = (x: number) => Math.round(x * 10) / 10;

const změř = (posuv: HTMLElement, tabulka: HTMLTableElement, klíčVýběru: string): Rozměry | undefined => {
  const hlavička = tabulka.querySelector<HTMLTableRowElement>("tr.program_casy");
  if (!hlavička) return undefined;

  const obdélníkPosuvu = posuv.getBoundingClientRect();
  const počátekX = obdélníkPosuvu.left - posuv.scrollLeft;
  const buňky = Array.from(hlavička.children).map((buňka) => buňka.getBoundingClientRect());
  const [roh, ...hodiny] = buňky;
  if (!roh || !hodiny.length) return undefined;

  const hodinyX = hodiny.map((hodina) => zaokrouhli(hodina.left - počátekX));
  const mezera = hodiny.length > 1 ? hodiny[1].left - hodiny[0].right : 0;
  hodinyX.push(zaokrouhli(hodiny[hodiny.length - 1].right + mezera - počátekX));

  const řádky = Array.from(tabulka.querySelectorAll<HTMLTableRowElement>("tr[data-skupina]"))
    .map((tr) => {
      const obdélník = tr.getBoundingClientRect();
      return {
        top: zaokrouhli(obdélník.top - obdélníkPosuvu.top),
        bottom: zaokrouhli(obdélník.bottom - obdélníkPosuvu.top),
        den: tr.dataset.den ?? "",
        skupina: tr.dataset.skupina ?? "",
      };
    });

  return {
    hodinyX,
    sloupecLinie: zaokrouhli(roh.right - počátekX),
    výškaHlavičky: zaokrouhli(roh.bottom - obdélníkPosuvu.top),
    řádky,
    klíčVýběru,
  };
};

const stejnéRozměry = (a: Rozměry | undefined, b: Rozměry | undefined) =>
  JSON.stringify(a) === JSON.stringify(b);

const omezenýPohyb = () =>
  window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ?? false;

type ProgramOrientaceProps = {
  posuvRef: RefObject<HTMLDivElement>,
  tabulkaRef: RefObject<HTMLTableElement>,
  /** Vrstva za tabulkou (šrafa uplynulého času mezi aktivitami). */
  vrstvaPodRef: RefObject<HTMLDivElement>,
  /** Vrstva nad tabulkou (čára aktuálního času). */
  vrstvaNadRef: RefObject<HTMLDivElement>,
  /** Ukázat v hlavičce i den (zobrazení přes všechny dny). */
  zobrazDen: boolean,
  /** Mění se s výběrem dne / zobrazení; k aktuálnímu času se posune jednou pro každý výběr. */
  klíčVýběru: string,
  /** Zobrazený ročník je ten běžící (jinak čára času nedává smysl). */
  ročníkAktuální: boolean,
};

export const ProgramOrientace: FunctionComponent<ProgramOrientaceProps> = (props) => {
  const { posuvRef, tabulkaRef, vrstvaPodRef, vrstvaNadRef, zobrazDen, klíčVýběru, ročníkAktuální } = props;

  const [rozměry, nastavRozměry] = useState<Rozměry>();
  const [sekce, nastavSekce] = useState<{ den: string, skupina: string }>();
  const [přilepená, nastavPřilepená] = useState(false);

  const lepkaRef = useRef<HTMLDivElement>(null);
  const pásRef = useRef<HTMLDivElement>(null);
  const štítekTeďRef = useRef<HTMLButtonElement>(null);

  const teď = useTeď();
  const čas = ročníkAktuální ? časVProgramu(teď) : undefined;

  // Hned po přepnutí výběru drží stav ještě rozměry předchozí tabulky (přeměří
  // se až v efektu); s nimi by čára i automatický posun vyšly pro starý den.
  const rozměryVýběru = rozměry?.klíčVýběru === klíčVýběru ? rozměry : undefined;
  const řádkyDne = čas && rozměryVýběru
    ? rozměryVýběru.řádky.filter((řádek) => řádek.den === čas.denKlíč)
    : [];
  const xTeď = čas && rozměryVýběru && řádkyDne.length
    ? xSloupce(rozměryVýběru.hodinyX, čas.sloupec)
    : undefined;

  // Hodnoty pro posluchače posuvu, ať se nemusí znovu registrovat při každé změně.
  const stavRef = useRef({ rozměry, xTeď, klíčVýběru });
  stavRef.current = { rozměry, xTeď, klíčVýběru };

  const přeměř = () => {
    const posuv = posuvRef.current;
    const tabulka = tabulkaRef.current;
    if (!posuv || !tabulka) return;
    const nové = změř(posuv, tabulka, stavRef.current.klíčVýběru);
    nastavRozměry((staré) => stejnéRozměry(staré, nové) ? staré : nové);
  };

  // Tabulka se překreslí s každou změnou dat nebo filtru a s ní tahle komponenta
  // s novými props – pak přeměříme; když se nic nezměnilo, stav zůstane. Vlastní
  // překreslení (sekce při posuvu, tik hodin) props nemění a neměří.
  useLayoutEffect(přeměř, [props]);

  useEffect(() => {
    const posuv = posuvRef.current;
    const tabulka = tabulkaRef.current;
    if (!posuv || !tabulka || typeof ResizeObserver === "undefined") return;
    const pozorovatel = new ResizeObserver(() => {
      přeměř();
      // Užší posuvná oblast (otevřený náhled aktivity) nemusí změnit polohy hodin
      // ani řádků, štítek času se ale musí vejít do nové šířky.
      srovnej();
    });
    pozorovatel.observe(posuv);
    pozorovatel.observe(tabulka);
    return () => {
      pozorovatel.disconnect();
    };
  }, []);

  /** Srovná hlavičku s posunem tabulky. Volá se při posuvu, proto přímo přes DOM. */
  const srovnej = () => {
    const { rozměry: r, xTeď: x } = stavRef.current;
    const posuv = posuvRef.current;
    const lepka = lepkaRef.current;
    const pás = pásRef.current;
    if (!r || !posuv || !lepka || !pás) return;

    // Všechno čtení rozvržení před zápisy, ať prohlížeč při posuvu nepřepočítává
    // rozvržení dvakrát za snímek.
    const posun = posuv.scrollLeft;
    const štítky = Array.from(pás.children as HTMLCollectionOf<HTMLElement>);
    const štítekTeď = štítekTeďRef.current;
    const šířky = štítky.map((štítek) => štítek.offsetWidth);
    const šířkaTeď = štítekTeď?.offsetWidth ?? 0;
    const šířkaPosuvu = posuv.clientWidth;
    const horníOkrajPosuvu = posuv.getBoundingClientRect().top;
    const obdélníkLepky = lepka.getBoundingClientRect();
    const obal = lepka.parentElement?.getBoundingClientRect();
    // panel může přesahovat lepku (odsazení, sekce pod hodinami na úzkém displeji)
    const spodekHlavičky = lepka.firstElementChild?.getBoundingClientRect().bottom ?? obdélníkLepky.bottom;

    pás.style.transform = `translateX(${-posun}px)`;

    // Nejlevější hodina, jejíž sloupec je ještě vidět, se přichytí k okraji
    // sloupce linií, dokud ji další hodina nevytlačí.
    const okraj = r.sloupecLinie + 6;

    // štítek aktuálního času; mimo viditelnou část stojí u okraje se šipkou
    let teďOd = Infinity;
    let teďDo = -Infinity;
    if (štítekTeď && x !== undefined) {
      const půlka = šířkaTeď / 2;
      const naObrazovce = x - posun;
      const min = okraj + půlka;
      const max = šířkaPosuvu - půlka - 4;
      const poloha = Math.max(min, Math.min(max, naObrazovce));
      teďOd = poloha - půlka;
      teďDo = poloha + půlka;
      štítekTeď.style.transform = `translateX(${teďOd}px)`;
      štítekTeď.classList.toggle("program_lepka_ted-vlevo", naObrazovce < min);
      štítekTeď.classList.toggle("program_lepka_ted-vpravo", naObrazovce > max);
    }

    for (let i = 0; i < štítky.length; i++) {
      const štítek = štítky[i];
      const začátek = r.hodinyX[i] - posun;
      const další = r.hodinyX[i + 1] - posun;
      // Přichycená hodina se drží u okraje; když se k ní blíží další, rozplyne se.
      const přichycení = začátek < okraj && další > okraj ? okraj - začátek : 0;
      štítek.style.transform = přichycení ? `translateX(${přichycení}px)` : "";
      // přichycený štítek má podklad o 6 px přesahující doleva (margin v CSS)
      const mezeraKDalší = další - (okraj - 6 + šířky[i]);
      štítek.style.opacity = přichycení
        ? String(Math.max(0, Math.min(1, (mezeraKDalší - 2) / 10)))
        : "";
      štítek.classList.toggle("program_lepka_hodina-prichycena", přichycení > 0);
      const od = začátek + přichycení;
      štítek.classList.toggle("program_lepka_hodina-zakryta", od < teďDo + 4 && od + šířky[i] > teďOd - 4);
    }

    // Přilepená = hlavička odjela od začátku tabulky. Sekce = první řádek,
    // který pod hlavičkou ještě aspoň kouskem vykukuje (mezery mezi řádky
    // a odsazení hlavičky by jinak ukázaly sekci, která už odjela).
    nastavPřilepená(!!obal && obdélníkLepky.top - obal.top > 1);

    const y = spodekHlavičky - horníOkrajPosuvu;
    const nalezený: Řádek | undefined = r.řádky.find((řádek) => řádek.bottom > y + 8)
      ?? r.řádky[r.řádky.length - 1];
    nastavSekce((stará) =>
      stará?.den === nalezený?.den && stará?.skupina === nalezený?.skupina
        ? stará
        : nalezený && { den: nalezený.den, skupina: nalezený.skupina }
    );
  };

  useLayoutEffect(srovnej, [rozměry, xTeď]);

  useEffect(() => {
    const posuv = posuvRef.current;
    if (!posuv) return;
    let snímek = 0;
    const naplánuj = () => {
      if (snímek) return;
      snímek = requestAnimationFrame(() => {
        snímek = 0;
        srovnej();
      });
    };
    posuv.addEventListener("scroll", naplánuj, { passive: true });
    // capture: posouvá se okno, nebo při „zvětšit“ obal programu přes celou obrazovku
    document.addEventListener("scroll", naplánuj, { passive: true, capture: true });
    window.addEventListener("resize", naplánuj);
    // Sekce pod hodinami se po přilepení rozbaluje; sekci pod ní určíme znovu, až doroste.
    const poPřechodu = (e: TransitionEvent) => {
      if (e.target instanceof Element && e.target.closest(".program_lepka")) naplánuj();
    };
    document.addEventListener("transitionend", poPřechodu);
    return () => {
      cancelAnimationFrame(snímek);
      posuv.removeEventListener("scroll", naplánuj);
      document.removeEventListener("scroll", naplánuj, { capture: true });
      window.removeEventListener("resize", naplánuj);
      document.removeEventListener("transitionend", poPřechodu);
    };
  }, []);

  /**
   * Posune tabulku vodorovně tak, aby čára byla zhruba ve třetině viditelné
   * části (je vidět i kus toho, co bylo). `iSvisle`: když čára není vidět ani
   * svisle (všechny dny, Můj program), posune i stránku na začátek běžícího dne.
   */
  const posuňNaTeď = (iSvisle = false) => {
    const posuv = posuvRef.current;
    const { rozměry: r, xTeď: x } = stavRef.current;
    if (!posuv || !r || x === undefined) return;
    const chování: ScrollBehavior = omezenýPohyb() ? "auto" : "smooth";

    const čára = vrstvaNadRef.current?.querySelector<HTMLElement>(".program_ted");
    const lepka = lepkaRef.current;
    if (iSvisle && čára && lepka) {
      const obdélník = čára.getBoundingClientRect();
      // Lišta přilepená nahoře: odsazení shora (panel v adminu) + hodiny + sekce.
      const odsazeníLišty = (parseFloat(getComputedStyle(lepka).top) || 0) + r.výškaHlavičky + 50;
      if (obdélník.bottom < odsazeníLišty || obdélník.top > window.innerHeight - 40) {
        // Svisle posouvá okno, nebo při „zvětšit“ obal programu. Ne scrollIntoView:
        // ten by plynule posouval i tabulku do strany a srazil se s posunem níž.
        const svislýPosuv = čára.closest<HTMLElement>(".programNahled_obalProgramu-zvetseny");
        const o = obdélník.top - odsazeníLišty;
        if (svislýPosuv) svislýPosuv.scrollBy({ top: o, behavior: chování });
        else window.scrollBy({ top: o, behavior: chování });
      }
    }

    const viditelná = posuv.clientWidth - r.sloupecLinie;
    posuv.scrollTo({
      left: Math.max(0, x - r.sloupecLinie - viditelná / 3),
      behavior: chování,
    });
  };

  // Při otevření dne, který právě běží, posuneme tabulku k aktuálnímu času.
  const posunutoProVýběr = useRef<string>();
  const čáraVidět = xTeď !== undefined;
  useEffect(() => {
    if (!čáraVidět || posunutoProVýběr.current === klíčVýběru) return;
    posunutoProVýběr.current = klíčVýběru;
    posuňNaTeď();
  }, [čáraVidět, klíčVýběru]);

  if (!rozměry) return null;

  const úzká = rozměry.sloupecLinie < ŠIROKÝ_SLOUPEC_LINIE;
  const sekceText = sekce
    ? (zobrazDen && sekce.den ? `${sekce.den} · ` : "") + (sekce.skupina || "–")
    : "";
  const sekceKlíč = sekce ? `${sekce.den}|${sekce.skupina}` : "";
  const hodinaTeď = xTeď !== undefined && čas ? Math.floor(čas.sloupec) : -1;

  const štítekSekce = sekceText
    ? <span class="program_lepka_sekce_text" key={sekceKlíč}>{sekceText}</span>
    : null;

  const top = řádkyDne.length ? Math.min(...řádkyDne.map((ř) => ř.top)) : 0;
  const bottom = řádkyDne.length ? Math.max(...řádkyDne.map((ř) => ř.bottom)) : 0;

  return (
    <>
      <div
        ref={lepkaRef}
        class={
          "program_lepka"
          + (přilepená ? " program_lepka-prilepena" : "")
          + (úzká ? " program_lepka-uzka" : " program_lepka-siroka")
        }
        style={{
          "--program-lepka-vyska": `${rozměry.výškaHlavičky}px`,
          "--program-sloupec-linie": `${rozměry.sloupecLinie}px`,
        }}
      >
        <div class="program_lepka_panel">
          <div class="program_lepka_hodiny">
            {/* hodiny jsou i v tabulce, čtečce stačí jednou */}
            <div class="program_lepka_okno" aria-hidden="true">
              <div class="program_lepka_pas" ref={pásRef}>
                {PROGRAM_ČASY.map((hodina, i) => (
                  <span
                    key={hodina}
                    class={"program_lepka_hodina" + (i === hodinaTeď ? " program_lepka_hodina-ted" : "")}
                    style={{ left: `${rozměry.hodinyX[i] ?? 0}px` }}
                  >
                    {hodina}:00
                  </span>
                ))}
              </div>
            </div>
            {!úzká && <div class="program_lepka_roh">{štítekSekce}</div>}
            {xTeď !== undefined && čas && (
              <button
                type="button"
                ref={štítekTeďRef}
                class="program_lepka_ted"
                title="Posunout na aktuální čas"
                aria-label={`Teď je ${čas.text}, posunout program na aktuální čas`}
                onClick={() => {
                  posuňNaTeď(true);
                }}
              >
                {čas.text}
              </button>
            )}
          </div>
          {úzká && <div class="program_lepka_sekce">{štítekSekce}</div>}
        </div>
      </div>
      {xTeď !== undefined && vrstvaPodRef.current && createPortal(
        <div
          class="program_ted_minulost"
          style={{
            left: `${rozměry.hodinyX[0]}px`,
            width: `${Math.max(0, xTeď - rozměry.hodinyX[0])}px`,
            top: `${top}px`,
            height: `${bottom - top}px`,
          }}
        />,
        vrstvaPodRef.current,
      )}
      {xTeď !== undefined && vrstvaNadRef.current && createPortal(
        <div
          class="program_ted"
          style={{
            transform: `translateX(${xTeď}px)`,
            top: `${top}px`,
            height: `${bottom - top}px`,
          }}
        >
          <div class="program_ted_cara" />
        </div>,
        vrstvaNadRef.current,
      )}
    </>
  );
};

ProgramOrientace.displayName = "ProgramOrientace";
