import React from "react";
import { useMemo } from "preact/hooks";
import Select, { GroupBase, GroupProps, MultiValueProps, OptionsOrGroups, components } from "react-select";
import { useAktivityFiltrované, useTagyPodleKategorie, useTagyPočetAktivit, useTagyVybranéPodleKategorie } from "../../../../store/program/selektory";
import { nastavFiltrTagů } from "../../../../store/program/slices/urlSlice";
import { t } from "../../../../i18n";
import { názevŠtítku } from "../../../../i18n/nazvy";
import { asValueLabel } from "../../../../utils";
import { menuNadProgramem } from "./menuNadProgramem";

export type TagValueLabel = {
  value: number;
  label: string;
  početMožností?: number;
  /** pokud číslo značí kolik vybráním této možnosti přibyde aktivit */
  početMožnostíNavíc?: boolean;
  jeNázevKategorie?: boolean;
}

export const formatOptionLabel = (data: TagValueLabel): React.ReactNode =>
  (
    <div class="react_select_option--container">
      <span>{data.label}</span>
      {data.početMožností !== undefined ? (
        <span class="react_select_option--badge">
          {data.početMožností === 0
            ? "-"
            : ((data?.početMožnostíNavíc ? "+" : "")
              + data.početMožností.toString())}
        </span>
      ) : undefined}
    </div>
  ) as any;

const MultiValueDefault = components.MultiValue;
export const MultiValueTagy = (props: MultiValueProps<TagValueLabel, true, GroupBase<TagValueLabel>>) => {
  const { data } = props;
  if (data?.jeNázevKategorie) {
    return (<div>{data?.label}:</div>);
  } else {
    return <MultiValueDefault {...props} />;
  }
};

const GroupDefault = components.Group;
export const GroupFlex: React.ComponentType<GroupProps<TagValueLabel, true, GroupBase<TagValueLabel>>> = (props) => {
  // TODO: použít class name a css
  props.children = <div style={{ display: "flex", flexWrap: "wrap" }}>
    {props.children}
  </div> as any;
  return <GroupDefault {...props} />;
};

type TFiltrTagůProps = {

};

export const FiltrTagů: React.FC<TFiltrTagůProps> = (props) => {
  const { } = props;

  const tagyPodleKategorie = useTagyPodleKategorie();
  const vybranéTagyPodleKategorie = useTagyVybranéPodleKategorie();
  const tagySPočtemAktivit = useTagyPočetAktivit();
  const početAktivit = useAktivityFiltrované().length;

  const tagyMožnosti: OptionsOrGroups<TagValueLabel, GroupBase<TagValueLabel>> = useMemo(
    () => tagyPodleKategorie.map(({ názevKategorie, tagy }) => ({
      label: názevKategorie,
      options: tagy
        .map(((tag) => {
          const valueLabel: TagValueLabel = {
            value: tag.id,
            label: názevŠtítku(tag),
          };
          const početAktivitTagu = tagySPočtemAktivit.get(tag.id) ?? -1;
          if (početAktivitTagu >= 0) {
            valueLabel.početMožností = početAktivitTagu;
            if (početAktivitTagu >= početAktivit) {
              valueLabel.početMožností = početAktivitTagu - početAktivit;
              valueLabel.početMožnostíNavíc = true;
            }
          }
          return valueLabel;
        }))
    })),
    [tagyPodleKategorie, tagySPočtemAktivit, početAktivit],
  );

  const vybranéTagySKategorií = useMemo(
    () => {
      return vybranéTagyPodleKategorie.flatMap(({ kategorie, názevKategorie, tagy }) => {
        // TODO: opravit typování (hodnotou je český název kategorie, jedinečný klíč popisku)
        const kat: TagValueLabel = { value: kategorie as any, label: názevKategorie, jeNázevKategorie: true };
        return [kat].concat(tagy.map(tag => ({
          value: tag.id,
          label: názevŠtítku(tag),
        }))
        );
      });
    }, [vybranéTagyPodleKategorie]);

  return <>
    <Select<TagValueLabel, true>
      placeholder={t("program.filtr.tagy")}
      options={tagyMožnosti}
      isMulti
      closeMenuOnSelect={false}
      value={vybranéTagySKategorií}
      onChange={(e) => {
        console.log(e);
        nastavFiltrTagů(e.filter(x => !x?.jeNázevKategorie).map((x) => x.value));
      }}
      components={{
        MultiValue: MultiValueTagy,
        Group: GroupFlex,
      }}
      formatOptionLabel={formatOptionLabel}
      styles={{
        menu: menuNadProgramem,
        option(base, props) {
          return {
            ...base,
            // flex: 1,
            minWidth: "180px",
            maxWidth: "180px",
          };
        },
      }}
    />
  </>;
};

FiltrTagů.displayName = "FiltrTagů";
