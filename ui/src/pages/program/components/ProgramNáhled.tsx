import { FunctionComponent } from "preact";
import { useEffect, useRef } from "preact/hooks";
import {
  useAktivitaNáhled, useTagy,
} from "../../../store/program/selektory";
import { skryjAktivitaNáhledId } from "../../../store/program/slices/urlSlice";
import { Obsazenost } from "./tabulka/Obsazenost";
import { KostymAktivity } from "./KostymAktivity";
import { jazykAktivity, názevJazykaVNáhledu, tagyZId } from "../../../utils";
import { cenyNáhledu } from "../../../i18n/program";

type ProgramNáhledProps = {};

// TODO: přihlašovátko ?
export const ProgramNáhled: FunctionComponent<ProgramNáhledProps> = (props) => {
  const {} = props;
  const aktivita = useAktivitaNáhled();
  const tagy = useTagy();

  const programNáhledTextRef = useRef<HTMLDivElement>(null);

  const jazyk = aktivita ? jazykAktivity(aktivita) : undefined;
  const názevJazyka = jazyk ? názevJazykaVNáhledu(jazyk) : undefined;
  const ceny = aktivita ? cenyNáhledu(aktivita) : undefined;

  const obalClass =
    "programNahled_obalNahledu" +
    (aktivita
      ? " programNahled_obalNahledu-viditelny programNahled_obalNahledu-maData"
      : "");

  useEffect(() => {
    programNáhledTextRef.current?.scroll?.(0, 0);
  }, [aktivita]);

  return (
    <div class={obalClass}>
      <div class="programNahled_nahled">
        <div class="programNahled_placeholder"></div>

        <div class="programNahled_obsah">
          <div
            class="programNahled_zaviratko"
            onClick={skryjAktivitaNáhledId}
          ></div>
          <div class="programNahled_hlavicka">
            <div
              class="programNahled_nazev"
              dangerouslySetInnerHTML={{ __html: aktivita?.nazev ?? "" }}
            ></div>
            {/* jméno si vypravěč píše sám, API ho posílá jako text */}
            <div class="programNahled_vypraveci">
              {aktivita?.vypraveci?.join?.(", ") ?? ""}
            </div>
            <div class="programNahled_stitky">
              {/* česká aktivita jen na anglické stránce a tiše, jako štítek „CZ“ v buňce programu */}
              {názevJazyka && (
                <div class={"programNahled_stitek programNahled_stitek-jazyk" + (jazyk === "cs" ? " programNahled_stitek-jazyk-cesky" : "")}>
                  {názevJazyka}
                </div>
              )}
              {tagyZId(aktivita?.stitkyId, tagy).map((x) => (
                <div class="programNahled_stitek">{x}</div>
              ))}
            </div>
            <KostymAktivity kostym={aktivita?.kostym} />
          </div>
          <div class="programNahled_text" ref={programNáhledTextRef}>
            <div
              class="programNahled_kratkyPopis"
              dangerouslySetInnerHTML={{ __html: aktivita?.kratkyPopis ?? "" }}
            ></div>
            <div
              class="programNahled_popis"
              dangerouslySetInnerHTML={{ __html: aktivita?.popis ?? "" }}
            ></div>
          </div>
          <div class="programNahled_paticka">
            <img class="programNahled_obrazek" src={aktivita?.obrazek} />
            <div class="programNahled_obsazenost">
              {` `}
              <Obsazenost
                obsazenost={aktivita?.obsazenost}
                prihlasovatelna={aktivita?.prihlasovatelna ?? false}
                probehnuta={aktivita?.probehnuta ?? false}
              />
            </div>
            <div
              class="programNahled_cas"
              dangerouslySetInnerHTML={{ __html: aktivita?.casText ?? "" }}
            ></div>
            <div class="programNahled_cena">
              {ceny === undefined ? " - " : ceny.cena}
              <p style={{ opacity: 0.3 }}>
                {ceny?.základní}
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
