import { useProgramStore } from ".";
import { Pohlavi, ApiUživatel } from "../../api/přihlášenýUživatel";
import { ProgramTabulkaVýběr, ProgramURLStav } from "./logic/url";
import { FiltrAktivit, filtrujAktivity, MapováníTagů, spočítejAktivityProŠtítky, vytvořMapováníTagů } from "./logic/aktivity";
import { PRÁZDNÉ_POLE } from "../../utils";
import { názvyLinií, štítkyPodleKategorie } from "../../i18n/nazvy";
import { useMemo } from "preact/hooks";
import { useShallow } from "zustand/react/shallow";
import { GAMECON_KONSTANTY } from "../../env";
import { Aktivita } from "./slices/programDataSlice";
import { NastaveniTymuData } from "./slices/všeobecnéSlice";

const useFiltrAktivitNeboZeStavu = (aktivitaFiltr?: FiltrAktivit): FiltrAktivit => {
  // Jen pole, podle kterých se filtruje: otevření náhledu aktivity (aktivitaNáhledId) ani jiná změna URL stavu
  // nesmí vrátit nový filtr, jinak by se program znovu filtroval a počítal při každém kliknutí. useShallow vrací
  // pořád tentýž objekt, dokud se žádné pole nezmění.
  const filtrZeStavu = useProgramStore(useShallow((s): FiltrAktivit => ({
    ročník: s.urlStav.ročník,
    výběr: s.urlStav.výběr,
    filtrPřihlašovatelné: s.urlStav.filtrPřihlašovatelné,
    filtrVolné: s.urlStav.filtrVolné,
    filtrLinie: s.urlStav.filtrLinie,
    filtrTagy: s.urlStav.filtrTagy,
    filtrStavAktivit: s.urlStav.filtrStavAktivit,
    filtrText: s.urlStav.filtrText,
    // URL stav používá klíč `zobrazInterni` (přepínač „Interní"), ale filtr
    // (filtrujAktivity) čte `filtrInterni`. Bez tohoto přemostění by
    // `filtrInterni` bylo vždy undefined → interní (nepublikované technické/
    // brigádnické) aktivity by se skrývaly pro všechny a tlačítko „Interní"
    // by nedělalo nic.
    filtrInterni: s.urlStav.zobrazInterni,
  })));

  return aktivitaFiltr ?? filtrZeStavu;
};

const useMapováníTagů = () => {
  const tagy = useTagy();

  const mapování: MapováníTagů =
    useMemo(() => vytvořMapováníTagů(tagy), [tagy]);

  return mapování;
};

/**
 * Všechny dotažené aktivity. Pole je pořád totéž, dokud se data aktivit nezmění (immer mění referenci jen změněných
 * částí stavu), takže na něm může stavět useMemo.
 */
export const useAktivity = (ročník?: number): Aktivita[] => {
  const podleRočníku = useProgramStore((s) => s.data.podleRočníku);

  return useMemo(
    () => ročník
      ? Object.values(podleRočníku[ročník]?.aktivityPodleId ?? {})
      // todo: tahle část se opakuje na více místech
      : Object.values(podleRočníku).flatMap(x => Object.values(x.aktivityPodleId)),
    [podleRočníku, ročník],
  );
};

/**
 * Aplikuje filtr na aktivity, pokud není předaný
 */
export const useAktivityFiltrované = (aktivitaFiltr?: FiltrAktivit): Aktivita[] => {
  const filtr = useFiltrAktivitNeboZeStavu(aktivitaFiltr);
  const mapaTagů = useMapováníTagů();

  // aktivity jen z ročníku filtru; filtrujAktivity už ročník neřeší
  const aktivity = useAktivity(filtr.ročník);
  const pohlavi = useÚčastníkPohlaví();

  return useMemo(
    () => filtrujAktivity(aktivity, filtr, mapaTagů, pohlavi),
    [aktivity, filtr, mapaTagů, pohlavi],
  );
};

/**
 * Aktuální stav dotahování aktivit pro daný ročník nebo z aktuálního filtru
 */
export const useAktivityStatus = (ročník?: number) => {
  const filtr = useFiltrAktivitNeboZeStavu();
  const ročníkZFiltru = ročník ?? filtr.ročník ?? GAMECON_KONSTANTY.ROCNIK;

  return useProgramStore(s=>s.dataStatus.podleRoku[ročníkZFiltru]);
};

export const useAktivita = (akitivitaId: number): Aktivita | undefined =>
  useProgramStore((s) => {
    for (const ročník of Object.values(s.data.podleRočníku)) {
      const aktivita = ročník.aktivityPodleId[akitivitaId];
      if (aktivita) return aktivita;
    }
  });

export const useAktivitaNáhled = (): Aktivita | undefined =>
  useProgramStore((s) => {
    for (const ročník of Object.values(s.data.podleRočníku)) {
      const aktivita = ročník.aktivityPodleId[s.urlStav.aktivitaNáhledId ?? -1];
      if (aktivita) return aktivita;
    }
  }
  // todo: použít shallow ?
  // , shallow
  );

/** Štítky po kategoriích, `kategorie` je český klíč, `názevKategorie` k zobrazení */
export const useTagyPodleKategorie = () => {
  const tagy = useTagy();

  const tagyPodleKategorie = useMemo(() => štítkyPodleKategorie(tagy), [tagy]);

  return tagyPodleKategorie;
};

/** Český název linie (klíč) → název pro čtenáře v jazyce stránky, ze všech načtených ročníků */
export const useNázvyLinií = (): Record<string, string> => {
  const podleRočníku = useProgramStore((s) => s.data.podleRočníku);

  return useMemo(
    () => názvyLinií(Object.values(podleRočníku).flatMap((ročník) => Object.values(ročník.aktivityPodleId))),
    [podleRočníku],
  );
};

export const useTagyVybranéPodleKategorie = () => {
  const urlStav = useUrlStav();
  const vybranéTagyId = urlStav.filtrTagy ?? PRÁZDNÉ_POLE;
  const tagyPodleKategorie = useTagyPodleKategorie();
  const vybranéTagyPodleKategorie = useMemo(
    () =>
      tagyPodleKategorie
        .map((skupina) => ({
          ...skupina,
          tagy: skupina.tagy.filter(tag => vybranéTagyId.some(x => x === tag.id))
        }))
        .filter(x => x.tagy.length)
    ,
    [tagyPodleKategorie, vybranéTagyId]);

  return vybranéTagyPodleKategorie;
};

/**
 * Kolik aktivit by zbylo po přidání štítku do filtru, podle id štítku.
 */
export const useTagyPočetAktivit = (): Map<number, number> => {
  const tagy = useTagy();
  const mapaTagů = useMapováníTagů();
  const filtr = useFiltrAktivitNeboZeStavu();
  const aktivity = useAktivity(filtr.ročník);
  const pohlavi = useÚčastníkPohlaví();

  return useMemo(
    () => spočítejAktivityProŠtítky(aktivity, filtr, tagy, mapaTagů, pohlavi),
    [tagy, aktivity, mapaTagů, filtr, pohlavi],
  );
};

/** URL stav bez otevřeného náhledu: odkazy karet v programu se nemusí překreslit, když se otevře náhled */
export const useUrlStavBezNáhledu = (): ProgramURLStav =>
  useProgramStore(useShallow((s) => ({ ...s.urlStav, aktivitaNáhledId: undefined })));

export const useUrlStav = (): ProgramURLStav => useProgramStore(s => s.urlStav);
export const useUrlVýběr = (): ProgramTabulkaVýběr => useProgramStore((s) => s.urlStav.výběr);
export const useUrlStavMožnostiDny = (): ProgramTabulkaVýběr[] => useProgramStore(s => s.urlStavMožnosti.dny);
export const useUrlStavMožnosti = () => useProgramStore(s => s.urlStavMožnosti);
export const useUrlStavStavyFiltr = () => useProgramStore(s => s.urlStav.filtrStavAktivit ?? []);

export const useÚčastník = (): ApiUživatel | undefined => useProgramStore(s => s.přihlášenýUživatel.ucastnik);
export const useÚčastníkPohlaví = (): Pohlavi | undefined => useProgramStore((s) => s.přihlášenýUživatel.ucastnik?.pohlavi);
export const useOperátor = (): ApiUživatel | undefined => useProgramStore(s => s.přihlášenýUživatel.operator);
export const useUživatelJeSefInfa = (): boolean => useProgramStore((s) => s.přihlášenýUživatel.ucastnik?.role?.sefInfa ?? false);

export const useFiltryOtevřené = (): boolean => useProgramStore(s => s.všeobecné.filtryOtevřené);
export const useOdhlasitModalAktivitaId = (): number | undefined => useProgramStore(s => s.všeobecné.modalOdhlásitAktivitaId);
export const useUpozorněníNaVěkModal = () => useProgramStore(s => s.všeobecné.modalUpozorněníNaVěk);
export const useNastaveniTymuModalAktivitaId = (): number | undefined => useProgramStore(s => s.všeobecné.nastaveniTymu?.aktivitaId);
export const useNastaveniTymuModalNazevAktivity = (): string | undefined => useProgramStore(s => s.všeobecné.nastaveniTymu?.nazevAktivity);
export const useNastaveniTymuModalData = (): NastaveniTymuData | undefined => useProgramStore(s => s.všeobecné.nastaveniTymu?.data);

export const useTagy = () => useProgramStore((s) => s.data.tagy);

