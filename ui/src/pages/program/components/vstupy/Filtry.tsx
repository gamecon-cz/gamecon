import { FunctionComponent } from "preact";
import { useCallback, useEffect, useState } from "preact/hooks";
import Select from "react-select";
import { GAMECON_KONSTANTY, ROKY } from "../../../../env";
import {
  useNázvyLinií,
  useUrlStav,
  useUrlStavMožnosti,
} from "../../../../store/program/selektory";
import {
  nastavFiltrJazyků,
  nastavFiltrLinií,
  nastavFiltrPřihlašovatelné,
  nastavFiltrRočník,
  nastavFiltrTextu,
  nastavFiltrVolné,
  přepniAutoRefresh,
  přepniBezÚčastníka,
  přepniPodleMístnosti,
  přepniZobrazInterni,
  přepniZobrazPrázdné,
} from "../../../../store/program/slices/urlSlice";

import "./ReactSelect.less";
import "./Filtry.less";
import { FiltrTagů } from "./FiltrŠtítků";
import { menuNadProgramem } from "./menuNadProgramem";
import { asValueLabel, JAZYKY_FILTRU, JazykFiltru, názevJazykaFiltru } from "../../../../utils";
import { t } from "../../../../i18n";
import { useProgramStore } from "../../../../store/program";
import { přepniKompaktní, přepniZvětšeno } from "../../../../store/program/slices/všeobecnéSlice";

type TFiltryProps = {
  otevřeno: boolean;
};

const ROKY_OPTIONS = ROKY.concat(GAMECON_KONSTANTY.ROCNIK)
  .map((x) => ({ value: x, label: x }))
  .reverse();

const jazykOption = (jazyk: JazykFiltru) => ({ value: jazyk, label: názevJazykaFiltru(jazyk) });

const JAZYKY_OPTIONS = JAZYKY_FILTRU.map(jazykOption);


export const Filtry: FunctionComponent<TFiltryProps> = (props) => {
  const { otevřeno } = props;

  const { ročník, filtrPřihlašovatelné, filtrVolné, filtrLinie, filtrJazyk, filtrText, podleMístnosti, bezÚčastníka, zobrazInterni, zobrazPrázdné, autoRefresh } = useUrlStav();

  const urlStavMožnosti = useUrlStavMožnosti();
  const názvyLinií = useNázvyLinií();
  // hodnota (i v URL) je český název linie, popisek v jazyce stránky
  const linieOption = (linie: string) => ({ value: linie, label: názvyLinií[linie] ?? linie });

  const { zvětšeno, kompaktní } = useProgramStore(s => s.všeobecné);
  const [odkazZkopírován, setOdkazZkopírován] = useState(0);

  useEffect(() => {
    if (!odkazZkopírován) return;
    const timeout = setTimeout(() => {
      setOdkazZkopírován(0);
    }, 1500);
    return () => { clearTimeout(timeout); };
  }, [odkazZkopírován]);

  const sdílejKlik = useCallback(() => {
    void navigator.clipboard.writeText(window.location.href);
    setOdkazZkopírován(Date.now());
  }, []);

  return (
    <>
      <div
        class={
          "program_filtry_container clearfix" +
          (otevřeno ? " program_filtry_container_otevreno" : "")
        }
      >
        <div style={{ display: "flex", gap: 16 }}>
          <div style={{ width: "120px" }}>
            <Select
              value={asValueLabel(ročník)}
              onChange={(e) => {
                nastavFiltrRočník(e?.value);
              }}
              options={ROKY_OPTIONS}
              styles={{ menu: menuNadProgramem }}
            />
          </div>
          <div style={{ flex: "1", maxWidth: "400px" }}>
            <Select
              placeholder={t("program.filtr.linie")}
              options={urlStavMožnosti.linie.map(linieOption)}
              closeMenuOnSelect={false}
              isMulti
              value={filtrLinie?.map(linieOption) ?? []}
              onChange={(e) => {
                nastavFiltrLinií(e.map((x) => x.value));
              }}
              styles={{ menu: menuNadProgramem }}
            />
          </div>
          <div style={{ flex: "1", maxWidth: "260px" }}>
            <Select
              placeholder={t("program.filtr.jazyk")}
              options={JAZYKY_OPTIONS}
              closeMenuOnSelect={false}
              isMulti
              value={filtrJazyk?.map(jazykOption) ?? []}
              onChange={(e) => {
                nastavFiltrJazyků(e.map((x) => x.value));
              }}
              styles={{ menu: menuNadProgramem }}
            />
          </div>
          <div style={{ flex: "1" }}>
            <FiltrTagů />
          </div>
          <div style={{ minWidth: "300px" }} class="formular_polozka">
            <input style={{ marginTop: 0, height: "38px" }} placeholder={t("program.filtr.hledat")}
              value={filtrText}
              onChange={(e)=>{
                nastavFiltrTextu(e.currentTarget.value);
              }}
            />
          </div>
        </div>

        <div style={{ display: "flex", justifyContent: "space-between", flexWrap:"wrap-reverse", gap: 8 }}>
          {GAMECON_KONSTANTY.JE_ADMIN && (
            <div class="skupina" style={{ display: "flex" }}>
              <button class={"program_filtry_tlacitko" + (podleMístnosti ? " aktivni" : "")} onClick={přepniPodleMístnosti}>Podle místnosti</button>
              <button class={"program_filtry_tlacitko" + (bezÚčastníka ? " aktivni" : "")} onClick={přepniBezÚčastníka}>Nepřihlášen</button>
              <button class={"program_filtry_tlacitko" + (zobrazInterni ? " aktivni" : "")} onClick={přepniZobrazInterni}>Interní</button>
              <button class={"program_filtry_tlacitko" + (zobrazPrázdné ? " aktivni" : "")} onClick={přepniZobrazPrázdné}>Prázdné</button>
              <button class={"program_filtry_tlacitko" + (autoRefresh ? " aktivni" : "")} onClick={přepniAutoRefresh}>Auto refresh</button>
            </div>
          )}
          <div class="skupina" style={{ display: "flex", flex:1, justifyContent:"flex-end"  }}>
            <button class={
              "program_filtry_tlacitko program_filtry_tlacitko_zvetsit" +
              (zvětšeno ? " aktivni" : "")
            } onClick={přepniZvětšeno}>{t("program.tlacitko.zvetsit")}</button>
            <button class={
              "program_filtry_tlacitko"
              + (odkazZkopírován ? " aktivni" : "")
            } onClick={sdílejKlik}
            >{t(odkazZkopírován ? "program.tlacitko.zkopirovano" : "program.tlacitko.sdilej")}</button>
            <button
              class={
                "program_filtry_tlacitko" +
                (filtrPřihlašovatelné ? " aktivni" : "")
              }
              onClick={() => {
                nastavFiltrPřihlašovatelné(!filtrPřihlašovatelné);
              }}
            >
              {t("program.tlacitko.prihlasovatelne")}
            </button>
            <button
              class={
                "program_filtry_tlacitko" +
                (filtrVolné ? " aktivni" : "")
              }
              onClick={() => {
                nastavFiltrVolné(!filtrVolné);
              }}
            >
              {t("program.tlacitko.volna_mista")}
            </button>
            <button class={
              "program_filtry_tlacitko"
              + (kompaktní ? " aktivni" : "")
            } onClick={přepniKompaktní}>{t("program.tlacitko.kompaktni")}</button>
          </div>
        </div>
      </div>
    </>
  );
};

Filtry.displayName = "Filtry";
