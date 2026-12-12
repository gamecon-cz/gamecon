import produce from "immer";
import { FunctionComponent, JSX } from "preact";
import { memo } from "preact/compat";
import { useMemo } from "preact/hooks";
import { jeNeúčast } from "../../../../api/program";
import { Pohlavi } from "../../../../api/přihlášenýUživatel";
import { generujUrl } from "../../../../store/program/logic/url";
import { useAktivita, useUrlStavBezNáhledu, useÚčastníkPohlaví } from "../../../../store/program/selektory";
import { nastavUrlAktivitaNáhledId } from "../../../../store/program/slices/urlSlice";
import { jazykAktivity, jePlnoZObsazenost, krátkýŠtítekJazyka, názevJazykaAktivity } from "../../../../utils";
import { Obsazenost } from "./Obsazenost";
import { Přihlašovátko } from "./Přihlašovátko";
import { Aktivita } from "../../../../store/program/slices/programDataSlice";
import { t } from "../../../../i18n";
import { názevLinie } from "../../../../i18n/nazvy";
import { SLOUPCŮ_ZA_HODINU, stylŠířkyBuňky } from "./seskupování";

export const tabulkaBuňkaAktivitaTřídy = (
  aktivita: Aktivita,
  pohlavi: Pohlavi | undefined
) => {
  const classes: string[] = [];
  if (jeNeúčast(aktivita.stavPrihlaseni)) {
    classes.push("neucast");
  } else if (
    aktivita.stavPrihlaseni &&
    aktivita.stavPrihlaseni !== "sledujici"
  ) {
    classes.push("prihlasen");
  }
  if (aktivita.vedu) {
    classes.push("organizator");
  }
  if (aktivita.stavPrihlaseni === "sledujici") {
    classes.push("sledujici");
  }
  if (aktivita.vdalsiVlne) {
    classes.push("vDalsiVlne");
  }
  if (aktivita.vBudoucnu) {
    classes.push("vBudoucnu");
  }

  if (aktivita.obsazenost && jePlnoZObsazenost(aktivita.obsazenost, pohlavi)) {
    classes.push("plno");
  }
  if (!classes.length) {
    classes.push("otevrene")
  }
  classes.push("aktivita")

  return classes.join(" ");
};

type TProgramTabulkaBuňkaProps = {
  aktivitaId: number;
  /** Kolik sloupců tabulky (čtvrthodin) aktivita zabírá, viz rozložŘádekDoSloupců */
  početSloupců: number;
  zobrazLinii?: boolean;
  kompaktní?: boolean;
  /**
   * Název místnosti, ve které se karta vypisuje. V zobrazení po místnostech
   * může být aktivita ve víc sálech zároveň, takže karta musí ukázat právě tu
   * místnost, do jejíhož řádku patří – ne vždy hlavní lokaci (mistnosti[0]).
   */
  lokaceNazev?: string;
};

// memo: tabulka se při změně stavu nepřekresluje celá, buňka se překreslí jen při změně své aktivity nebo filtrů
export const ProgramTabulkaBuňka: FunctionComponent<
  TProgramTabulkaBuňkaProps
> = memo((props) => {
  const { aktivitaId, početSloupců, zobrazLinii, kompaktní, lokaceNazev } = props;

  const aktivita = useAktivita(aktivitaId);
  const pohlavi = useÚčastníkPohlaví();
  // bez náhledu: otevření náhledu jiné aktivity nepřekreslí všechny buňky programu
  const urlStav = useUrlStavBezNáhledu();
  const odkazNáhledu = useMemo(
    () => generujUrl(
      produce(urlStav, (s) => {
        s.aktivitaNáhledId = aktivitaId;
      })
    ),
    [urlStav, aktivitaId],
  );

  const onAktivitaOdkazKlik = (
    e: JSX.TargetedMouseEvent<HTMLAnchorElement>
  ) => {
    e.preventDefault();
    nastavUrlAktivitaNáhledId(aktivitaId);
  };

  if (!aktivita) return <></>;

  // V zobrazení po místnostech dostaneme název místnosti řádku (lokaceNazev) –
  // jinak (linie/den) padneme zpět na hlavní lokaci aktivity.
  const zobrazenáLokace = lokaceNazev ?? aktivita.mistnosti?.[0]?.nazev;

  const jazyk = jazykAktivity(aktivita);
  const štítekJazyka = krátkýŠtítekJazyka(jazyk);

  // Do buňky kratší než hodina se název nevejde celý, ukáže se aspoň v bublině.
  const kratšíNežHodina = početSloupců < SLOUPCŮ_ZA_HODINU;
  const buňkaTřída = kratšíNežHodina ? "program_kratkaAktivita" : undefined;
  const odkazTitulek = kratšíNežHodina ? aktivita.nazev : undefined;

  return !kompaktní ? (
    <>
      <td colSpan={početSloupců} style={stylŠířkyBuňky(početSloupců)} class={buňkaTřída}>
        <div class={tabulkaBuňkaAktivitaTřídy(aktivita, pohlavi)}>
          <a
            href={odkazNáhledu}
            class="programNahled_odkaz"
            title={odkazTitulek}
            onClick={onAktivitaOdkazKlik}
          >
            {aktivita.nazev}
          </a>
          {štítekJazyka && (
            // title čtečka u obyčejného spanu nepřečte, proto plný název ve skrytém textu
            <span class={"program_jazyk" + (jazyk === "cs" ? " program_jazyk-cesky" : "")} title={názevJazykaAktivity(jazyk)}>
              <span aria-hidden="true">{štítekJazyka}</span>
              <span class="program_jazyk_nazev">{názevJazykaAktivity(jazyk)}</span>
            </span>
          )}
          <Obsazenost
            obsazenost={aktivita.obsazenost}
            prihlasovatelna={aktivita.prihlasovatelna ?? false}
            probehnuta={aktivita.probehnuta ?? false}
          />
          <Přihlašovátko akitivitaId={aktivita.id} />
          {zobrazenáLokace && (
            <div class="program_lokace">{zobrazenáLokace}</div>
          )}
          {aktivita.kostym?.nazev && (
            <div class="program_kostym">{t("program.tabulka.kostym", { kostym: aktivita.kostym.nazev })}</div>
          )}
          {zobrazLinii ? (
            <span class="program_osobniTyp">{názevLinie(aktivita)}</span>
          ) : undefined}
        </div>
      </td>
    </>
  ) : (
    <>
      <td colSpan={početSloupců} style={stylŠířkyBuňky(početSloupců)} class={buňkaTřída}>
        <div class={"kompaktni " + tabulkaBuňkaAktivitaTřídy(aktivita, pohlavi)} >
          <a
            href={odkazNáhledu}
            class="programNahled_odkaz"
            title={odkazTitulek}
            onClick={onAktivitaOdkazKlik}
          >
            {aktivita.nazev}
          </a>
        </div>
      </td>
    </>
  );
});

ProgramTabulkaBuňka.displayName = "ProgramTabulkaBuňka";
