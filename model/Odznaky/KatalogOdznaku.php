<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\Aktivita\TypAktivity;

/**
 * Všechny odznaky na jednom místě. Nový odznak = jedna položka v {@see self::getObecneDefinice()};
 * odznaky linií vznikají samy z tabulky typů aktivit, linie tu má nanejvýš vlastní název a prahy.
 *
 * Prahy jsou nastavené podle skutečné historie (2009 až 2026): bronz má zhruba třetina až polovina lidí,
 * kterých se odznak týká, zlato jednotky procent.
 */
class KatalogOdznaku
{
    /**
     * Docházka na aktivity se eviduje od roku 2012, starší ročníky pamatuje jen role přítomnosti
     */
    public const PRVNI_ROCNIK_S_DOCHAZKOU = 2012;

    private const array PRAHY_LINIE = [1, 5, 15];

    /**
     * Linie, kde je aktivit za ročník tak málo, že by obecné prahy byly nedosažitelné.
     * U turnajových linií (LKD, DrD, D&D/JaD) se kola jednoho turnaje počítají jako jedna aktivita,
     * takže jde o turnaje: D&D/JaD a od roku 2014 DrD jeden za ročník, LKD dva až tři.
     */
    private const array PRAHY_LINII = [
        TypAktivity::DESKOHERNA => [1, 3, 5],
        TypAktivity::DND        => [1, 2, 4],
        TypAktivity::DRD        => [1, 4, 10],
        TypAktivity::LKD        => [1, 3, 8],
        TypAktivity::WORKSHOP   => [1, 2, 4],
    ];

    /**
     * Linie bez vlastního názvu odznaku ho má pojmenovaný po sobě
     */
    private const array NAZVY_ODZNAKU_LINII = [
        TypAktivity::TURNAJ_V_DESKOVKACH => 'U turnajového stolu',
        TypAktivity::LARP                => 'V kůži postavy',
        TypAktivity::PREDNASKA           => 'Hlad po vědění',
        TypAktivity::RPG                 => 'Kostky a představivost',
        TypAktivity::WORKSHOP            => 'Zlaté ručičky',
        TypAktivity::WARGAMING           => 'Polní tažení',
        TypAktivity::BONUS               => 'V pohybu',
        TypAktivity::LKD                 => 'Legenda klubu',
        TypAktivity::DRD                 => 'Dračí doupě',
        TypAktivity::EPIC                => 'Velká hra',
        TypAktivity::DOPROVODNY_PROGRAM  => 'Duše večírku',
        TypAktivity::DESKOHERNA          => 'Stůl plný her',
        TypAktivity::DND                 => 'Družina na turnaji',
    ];

    private const array AKTIVITA = ['aktivitu', 'aktivity', 'aktivit'];
    private const array ROCNIK = ['ročník', 'ročníky', 'ročníků'];
    private const array KATEGORIE_PORADI = [
        KategorieOdznaku::UCAST,
        KategorieOdznaku::HRANI,
        KategorieOdznaku::OBJEVOVANI,
        KategorieOdznaku::LINIE,
        KategorieOdznaku::VYPRAVENI,
    ];

    /**
     * Všechny odznaky v pořadí kategorií a v nich v pořadí zápisu, linie podle pořadí v menu.
     *
     * @param array<TypAktivity> $linie všechny typy aktivit kromě interních
     *
     * @return list<DefiniceOdznaku>
     */
    public static function getDefinice(array $linie): array
    {
        $definice = [...self::getObecneDefinice(), ...self::getDefiniceLinii($linie)];
        $poradi = [];
        foreach (self::KATEGORIE_PORADI as $poradiKategorie => $kategorie) {
            $poradi[$kategorie->value] = $poradiKategorie;
        }
        // usort je od PHP 8.0 stabilní, pořadí uvnitř kategorie zůstává
        usort(
            $definice,
            static fn (DefiniceOdznaku $jedna, DefiniceOdznaku $druha) => $poradi[$jedna->kategorie->value]
                <=> $poradi[$druha->kategorie->value],
        );

        return $definice;
    }

    /**
     * Linie už neběží: není v menu webu nebo není aktivní
     */
    public static function isLinieLegacy(TypAktivity $linie): bool
    {
        return ! $linie->isVMenu() || ! $linie->isAktivni();
    }

    /**
     * @return list<DefiniceOdznaku>
     */
    private static function getObecneDefinice(): array
    {
        return [
            new DefiniceOdznaku(
                kod: 'rocniky',
                nazev: 'Letokruhy',
                popis: 'Za každý ročník GameConu, na který dorazíš.',
                kategorie: KategorieOdznaku::UCAST,
                prahy: [2, 5, 10],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetRocniku(),
                jednotka: self::ROCNIK,
            ),
            new DefiniceOdznaku(
                kod: 'serie-rocniku',
                nazev: 'Bez přestávky',
                popis: 'Za ročníky GameConu v řadě za sebou, bez vynechání.',
                kategorie: KategorieOdznaku::UCAST,
                prahy: [3, 5, 8],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getNejdelsiSerieRocniku(),
                jednotka: ['ročník v řadě', 'ročníky v řadě', 'ročníků v řadě'],
                vTipech: false,
            ),
            new DefiniceOdznaku(
                kod: 'stara-skola',
                nazev: 'Stará škola',
                popis: 'Za účast na GameConu v jeho prvních letech, před rokem ' . self::PRVNI_ROCNIK_S_DOCHAZKOU . '.',
                kategorie: KategorieOdznaku::UCAST,
                prahy: [1],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetRocnikuPred(self::PRVNI_ROCNIK_S_DOCHAZKOU),
                jednotka: self::ROCNIK,
                legacy: true,
            ),
            new DefiniceOdznaku(
                kod: 'aktivity',
                nazev: 'Plný program',
                popis: 'Za každou aktivitu, které se zúčastníš. Kola jednoho turnaje jsou jedna aktivita.',
                kategorie: KategorieOdznaku::HRANI,
                prahy: [5, 25, 75],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetAktivit(),
                jednotka: self::AKTIVITA,
            ),
            new DefiniceOdznaku(
                kod: 'hodiny',
                nazev: 'Hodiny ve hře',
                popis: 'Za hodiny strávené na aktivitách.',
                kategorie: KategorieOdznaku::HRANI,
                prahy: [24, 100, 250],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetHodin(),
                jednotka: ['hodinu', 'hodiny', 'hodin'],
            ),
            new DefiniceOdznaku(
                kod: 'maraton',
                nazev: 'Maraton',
                popis: 'Za co nejvíc aktivit během jediného ročníku.',
                kategorie: KategorieOdznaku::HRANI,
                prahy: [5, 8, 12],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getNejvicAktivitZaRocnik(),
                jednotka: ['aktivitu v jednom ročníku', 'aktivity v jednom ročníku', 'aktivit v jednom ročníku'],
                vTipech: false,
            ),
            new DefiniceOdznaku(
                kod: 'nahradnik',
                nazev: 'Skok do hry',
                popis: 'Za aktivity, na které naskočíš jako náhradník místo někoho, kdo nedorazil.',
                kategorie: KategorieOdznaku::HRANI,
                prahy: [1, 3, 5],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetNaskokuJakoNahradnik(),
                jednotka: ['naskočení jako náhradník', 'naskočení jako náhradník', 'naskočení jako náhradník'],
            ),
            new DefiniceOdznaku(
                kod: 'turnaje',
                nazev: 'Turnajová horečka',
                popis: 'Za turnaje, kterých se zúčastníš. Kola jednoho turnaje se počítají jednou.',
                kategorie: KategorieOdznaku::HRANI,
                prahy: [1, 5, 15],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetTurnaju(),
                jednotka: ['turnaj', 'turnaje', 'turnajů'],
            ),
            new DefiniceOdznaku(
                kod: 'tymy',
                nazev: 'Týmový duch',
                popis: 'Za týmové aktivity, do kterých se pustíš s družinou nebo týmem.',
                kategorie: KategorieOdznaku::HRANI,
                prahy: [1, 4, 10],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetTymovychAktivit(),
                jednotka: ['týmovou aktivitu', 'týmové aktivity', 'týmových aktivit'],
            ),
            new DefiniceOdznaku(
                kod: 'ruzne-linie',
                nazev: 'Objevitelské cesty',
                popis: 'Za různé programové linie, které vyzkoušíš.',
                kategorie: KategorieOdznaku::OBJEVOVANI,
                prahy: [3, 5, 8],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetLinii(),
                jednotka: ['linii', 'linie', 'linií'],
            ),
            new DefiniceOdznaku(
                kod: 'pestry-rocnik',
                nazev: 'Od všeho trochu',
                popis: 'Za co nejvíc různých linií během jediného ročníku.',
                kategorie: KategorieOdznaku::OBJEVOVANI,
                prahy: [3, 4, 6],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getNejvicLiniiZaRocnik(),
                jednotka: ['linii v jednom ročníku', 'linie v jednom ročníku', 'linií v jednom ročníku'],
                vTipech: false,
            ),
            new DefiniceOdznaku(
                kod: 'vedene-aktivity',
                nazev: 'V čele stolu',
                popis: 'Za aktivity, které pro ostatní povedeš.',
                kategorie: KategorieOdznaku::VYPRAVENI,
                prahy: [1, 10, 30],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetVedenychAktivit(),
                jednotka: ['vedenou aktivitu', 'vedené aktivity', 'vedených aktivit'],
            ),
            new DefiniceOdznaku(
                kod: 'rocniky-vypraveni',
                nazev: 'Stálice programu',
                popis: 'Za ročníky, ve kterých vedeš aspoň jednu aktivitu.',
                kategorie: KategorieOdznaku::VYPRAVENI,
                prahy: [2, 5, 8],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetRocnikuVypraveni(),
                jednotka: ['ročník s vlastní aktivitou', 'ročníky s vlastní aktivitou', 'ročníků s vlastní aktivitou'],
            ),
            new DefiniceOdznaku(
                kod: 'obe-strany-stolu',
                nazev: 'Z obou stran stolu',
                popis: 'Za ročníky, ve kterých aktivitu vedeš a jiné se zúčastníš.',
                kategorie: KategorieOdznaku::VYPRAVENI,
                prahy: [1, 3, 6],
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetRocnikuHraniIVypraveni(),
                jednotka: ['ročník s vedením i hraním', 'ročníky s vedením i hraním', 'ročníků s vedením i hraním'],
            ),
        ];
    }

    /**
     * Jeden odznak za každou linii. Linie, která už neběží, dává legacy odznak.
     *
     * @param array<TypAktivity> $linie
     *
     * @return list<DefiniceOdznaku>
     */
    private static function getDefiniceLinii(array $linie): array
    {
        $linie = array_values($linie);
        usort(
            $linie,
            static fn (TypAktivity $jedna, TypAktivity $druha) => [(int) $jedna->poradi(), $jedna->id()]
                <=> [(int) $druha->poradi(), $druha->id()],
        );
        $definice = [];
        foreach ($linie as $typ) {
            $idTypu = $typ->id();
            $legacy = self::isLinieLegacy($typ);
            $nazevLinie = (string) $typ->nazev();
            $definice[] = new DefiniceOdznaku(
                kod: 'linie-' . $idTypu,
                nazev: self::NAZVY_ODZNAKU_LINII[$idTypu] ?? mb_ucfirst($nazevLinie),
                popis: $legacy
                    ? "Za účast na aktivitách linie {$nazevLinie}, která už v programu není."
                    : "Za účast na aktivitách linie {$nazevLinie}.",
                kategorie: KategorieOdznaku::LINIE,
                prahy: self::PRAHY_LINII[$idTypu] ?? self::PRAHY_LINIE,
                hodnota: static fn (SouhrnUcasti $souhrn) => $souhrn->getPocetAktivitVLinii($idTypu),
                jednotka: self::AKTIVITA,
                legacy: $legacy,
                linie: $typ,
            );
        }

        return $definice;
    }
}
