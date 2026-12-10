<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\SystemoveNastaveni\SystemoveNastaveni;

/**
 * Odznaky jednoho uživatele, jeho postup v nich a tipy, co zkusit příště.
 *
 * Všechno se počítá za běhu z historie ({@see SouhrnUcasti}), nic se neukládá.
 * Historie se načte při prvním dotazu čtyřmi databázovými dotazy, další volání už na databázi nesahají.
 */
class OdznakyUzivatele
{
    private const int TIPU_NA_LINIE_NEJMENE = 2;

    private ?SouhrnUcasti $souhrn = null;

    /**
     * @var list<Odznak>|null
     */
    private ?array $odznaky = null;

    /**
     * @param int                     $rocnik letošní ročník, {@see SystemoveNastaveni::rocnik()}
     * @param \DateTimeInterface|null $ted    kvůli letošním aktivitám (vedeným i jen s přihláškou), které se počítají až po skončení
     */
    public function __construct(
        private readonly int $idUzivatele,
        private readonly int $rocnik,
        private readonly ?\DateTimeInterface $ted = null,
    ) {
    }

    public static function proUzivatele(
        \Uzivatel $uzivatel,
        SystemoveNastaveni $systemoveNastaveni,
    ): self {
        return new self((int) $uzivatel->id(), $systemoveNastaveni->rocnik(), $systemoveNastaveni->ted());
    }

    /**
     * Souhrn historie: ročníky, aktivity, linie, hodiny, vyprávění
     */
    public function getSouhrn(): SouhrnUcasti
    {
        return $this->souhrn ??= SouhrnUcasti::nacti($this->idUzivatele, $this->rocnik, $this->ted);
    }

    /**
     * Odznaky k zobrazení: všechny, které jdou získat, ať už je uživatel má, nebo ne,
     * a z legacy odznaků jen ty získané. V pořadí kategorií, linie podle pořadí v menu.
     *
     * @return list<Odznak>
     */
    public function getOdznaky(): array
    {
        if ($this->odznaky === null) {
            $souhrn = $this->getSouhrn();
            $this->odznaky = [];
            foreach (KatalogOdznaku::getDefinice($souhrn->getVsechnyLinie()) as $definice) {
                $odznak = new Odznak($definice, ($definice->hodnota)($souhrn));
                if ($odznak->isZiskany() || ! $odznak->isLegacy()) {
                    $this->odznaky[] = $odznak;
                }
            }
        }

        return $this->odznaky;
    }

    /**
     * @return list<Odznak> jen získané (aspoň nejnižší stupeň), včetně legacy
     */
    public function getZiskaneOdznaky(): array
    {
        return array_values(array_filter(
            $this->getOdznaky(),
            static fn (Odznak $odznak) => $odznak->isZiskany(),
        ));
    }

    /**
     * @return array<string, list<Odznak>> hodnota {@see KategorieOdznaku} => odznaky; prázdná kategorie chybí
     */
    public function getOdznakyPodleKategorii(): array
    {
        $podleKategorii = [];
        foreach ($this->getOdznaky() as $odznak) {
            $podleKategorii[$odznak->getKategorie()->value][] = $odznak;
        }

        return $podleKategorii;
    }

    public function getOdznak(string $kod): ?Odznak
    {
        foreach ($this->getOdznaky() as $odznak) {
            if ($odznak->getKod() === $kod) {
                return $odznak;
            }
        }

        return null;
    }

    /**
     * Co zkusit příště, jen z toho, co ještě existuje.
     *
     * Nejdřív nejbližší další stupně odznaků, na kterých už uživatel pracuje (od nejrozpracovanějšího),
     * potom linie z menu webu, kde ještě nebyl, ani se tam letos nepřihlásil a žádnou aktivitu v nich nevede ani nevedl
     * (v pořadí menu). Pro linie zůstávají vyhrazená aspoň dvě místa, pokud nějaké nevyzkoušené jsou.
     *
     * @return list<Tip>
     */
    public function getTipy(int $nejvic = 5): array
    {
        if ($nejvic <= 0) {
            return [];
        }
        $tipyNaStupne = $this->getTipyNaDalsiStupne();
        $tipyNaLinie = $this->getTipyNaNoveLinie();

        $mistProLinie = min(count($tipyNaLinie), self::TIPU_NA_LINIE_NEJMENE, $nejvic);
        $stupne = array_slice($tipyNaStupne, 0, $nejvic - $mistProLinie);
        $linie = array_slice($tipyNaLinie, 0, $nejvic - count($stupne));

        return [...$stupne, ...$linie];
    }

    /**
     * @return list<Tip>
     */
    private function getTipyNaDalsiStupne(): array
    {
        $odznaky = array_values(array_filter(
            $this->getOdznaky(),
            // odznak, na kterém ještě nezačal, není „blízko“; nevyzkoušené linie mají vlastní tipy
            static fn (Odznak $odznak) => $odznak->isVTipech() && $odznak->getHodnota() > 0 && $odznak->getDalsiStupen() !== null,
        ));
        usort(
            $odznaky,
            static fn (Odznak $jeden, Odznak $druhy) => [$druhy->getPostup(), $jeden->getZbyvaDoDalsihoStupne()]
                <=> [$jeden->getPostup(), $druhy->getZbyvaDoDalsihoStupne()],
        );

        return array_map(
            static fn (Odznak $odznak) => new Tip(
                TypTipu::DALSI_STUPEN,
                $odznak->isBezStupnu()
                    ? "Ještě {$odznak->getZbyvaSJednotkou()} do odznaku {$odznak->getNazev()}."
                    : "Ještě {$odznak->getZbyvaSJednotkou()} do {$odznak->getDalsiStupen()->getNazevVeDruhemPadu()} odznaku {$odznak->getNazev()}.",
                $odznak,
                $odznak->getLinie(),
            ),
            $odznaky,
        );
    }

    /**
     * @return list<Tip>
     */
    private function getTipyNaNoveLinie(): array
    {
        $souhrn = $this->getSouhrn();
        $tipy = [];
        foreach ($this->getOdznaky() as $odznak) {
            $linie = $odznak->getLinie();
            if ($linie === null
                || $odznak->getHodnota() > 0
                || $odznak->isLegacy()
                // už se tam letos přihlásil, jen se to ještě nepočítá jako účast
                || $souhrn->isLetosPrihlasenVLinii($linie->id())
                // linii, kterou sám vede (i letos poprvé a teprve povede), zná, nová pro něj není
                || $souhrn->isVypravecVLinii($linie->id())
            ) {
                continue;
            }
            $tipy[] = new Tip(
                TypTipu::NOVA_LINIE,
                'Nová linie k vyzkoušení: ' . $linie->nazev() . '.',
                $odznak,
                $linie,
            );
        }

        return $tipy;
    }
}
