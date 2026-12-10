<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\Aktivita\TypAktivity;
use Gamecon\Web\TvarPodlePoctu;

/**
 * Odznak jednoho uživatele: předpis odznaku a kam se v něm uživatel dostal.
 * Texty jsou prostý text, stránka si je escapuje sama.
 */
readonly class Odznak
{
    public function __construct(
        private DefiniceOdznaku $definice,
        private int $hodnota,
    ) {
    }

    /**
     * Stálý kód, např. „aktivity“ nebo „linie-4“ (linie-<ID typu aktivit>); hodí se do CSS třídy a kotvy
     */
    public function getKod(): string
    {
        return $this->definice->kod;
    }

    public function getNazev(): string
    {
        return $this->definice->nazev;
    }

    /**
     * Za co se odznak získává
     */
    public function getPopis(): string
    {
        return $this->definice->popis;
    }

    public function getKategorie(): KategorieOdznaku
    {
        return $this->definice->kategorie;
    }

    /**
     * Linie, ke které se odznak váže, jinak null
     */
    public function getLinie(): ?TypAktivity
    {
        return $this->definice->linie;
    }

    /**
     * Prahy stupňů vzestupně. Odznak bez stupňů má jediný práh pod klíčem „zlaty“.
     *
     * @return array<string, int> hodnota {@see StupenOdznaku} => práh
     */
    public function getPrahy(): array
    {
        $prahy = [];
        foreach ($this->getStupne() as $poradi => $stupen) {
            $prahy[$stupen->value] = $this->definice->prahy[$poradi];
        }

        return $prahy;
    }

    /**
     * Odznak má jediný práh, žádné stupně
     */
    public function isBezStupnu(): bool
    {
        return count($this->definice->prahy) === 1;
    }

    /**
     * Čeho uživatel dosáhl (počet aktivit, ročníků, hodin... podle odznaku)
     */
    public function getHodnota(): int
    {
        return $this->hodnota;
    }

    /**
     * Hodnota slovy ve 4. pádu, do věty „Máš 7 aktivit“ nebo „Máš 1 aktivitu“
     */
    public function getHodnotaSJednotkou(): string
    {
        return $this->hodnota . ' ' . $this->getJednotka($this->hodnota);
    }

    /**
     * Dosažený stupeň, null když odznak ještě nemá
     */
    public function getStupen(): ?StupenOdznaku
    {
        $dosazeny = null;
        foreach ($this->getStupne() as $poradi => $stupen) {
            if ($this->hodnota >= $this->definice->prahy[$poradi]) {
                $dosazeny = $stupen;
            }
        }

        return $dosazeny;
    }

    public function isZiskany(): bool
    {
        return $this->hodnota >= $this->definice->prahy[0];
    }

    /**
     * Věta, kterou se uživatel odznakem pochlubí, v první osobě a bez osobních údajů:
     * „Mám na GameConu zlatý odznak Plný program za 92 aktivit. A ty?“; null u nezískaného.
     * Jednotka je ve 4. pádu, proto „za“ a ne dvojtečka. Legacy odznak je vzpomínka a už ho získat nejde,
     * místo výzvy se proto ptá, jestli si na tu dobu čtenář vzpomíná.
     */
    public function getTextKeSdileni(): ?string
    {
        $stupen = $this->getStupen();
        if ($stupen === null) {
            return null;
        }
        $odznak = ($this->isBezStupnu() ? '' : $stupen->getNazev() . ' ')
            . "odznak {$this->getNazev()} za {$this->getHodnotaSJednotkou()}";

        return $this->isLegacy()
            ? "Mám z GameConu na památku {$odznak}. Pamatuješ?"
            : "Mám na GameConu {$odznak}. A ty?";
    }

    /**
     * Už v něm nejde postoupit (patří k linii, která neběží, nebo k uzavřené době).
     * Stránka ho ukazuje jen získaný; {@see OdznakyUzivatele::getOdznaky()} nezískané legacy odznaky ani nevrací.
     */
    public function isLegacy(): bool
    {
        return $this->definice->legacy;
    }

    /**
     * Smí se nabízet v tipech „ještě N do dalšího stupně“, viz {@see DefiniceOdznaku}
     */
    public function isVTipech(): bool
    {
        return $this->definice->vTipech && ! $this->definice->legacy;
    }

    /**
     * Má nejvyšší stupeň
     */
    public function isNaMaximu(): bool
    {
        return $this->hodnota >= $this->definice->prahy[count($this->definice->prahy) - 1];
    }

    /**
     * Stupeň, ke kterému teď míří; null na maximu a u legacy odznaku
     */
    public function getDalsiStupen(): ?StupenOdznaku
    {
        if ($this->isLegacy()) {
            return null;
        }
        foreach ($this->getStupne() as $poradi => $stupen) {
            if ($this->hodnota < $this->definice->prahy[$poradi]) {
                return $stupen;
            }
        }

        return null;
    }

    /**
     * Práh dalšího stupně; null na maximu a u legacy odznaku
     */
    public function getDalsiPrah(): ?int
    {
        $dalsiStupen = $this->getDalsiStupen();

        return $dalsiStupen === null
            ? null
            : $this->getPrahy()[$dalsiStupen->value];
    }

    /**
     * Kolik chybí do dalšího stupně; null na maximu a u legacy odznaku
     */
    public function getZbyvaDoDalsihoStupne(): ?int
    {
        $dalsiPrah = $this->getDalsiPrah();

        return $dalsiPrah === null
            ? null
            : $dalsiPrah - $this->hodnota;
    }

    /**
     * Kolik chybí slovy, např. „2 aktivity“; null na maximu a u legacy odznaku
     */
    public function getZbyvaSJednotkou(): ?string
    {
        $zbyva = $this->getZbyvaDoDalsihoStupne();

        return $zbyva === null
            ? null
            : $zbyva . ' ' . $this->getJednotka($zbyva);
    }

    /**
     * Postup k dalšímu stupni od nuly, 0.0 až 1.0, pro ukazatel průběhu.
     * Na maximu a u získaného legacy odznaku 1.0.
     */
    public function getPostup(): float
    {
        $dalsiPrah = $this->getDalsiPrah();
        if ($dalsiPrah === null) {
            return $this->isZiskany()
                ? 1.0
                : 0.0;
        }

        return max(0.0, min(1.0, $this->hodnota / $dalsiPrah));
    }

    /**
     * @return list<StupenOdznaku>
     */
    private function getStupne(): array
    {
        return $this->isBezStupnu()
            ? [StupenOdznaku::ZLATY]
            : [StupenOdznaku::BRONZOVY, StupenOdznaku::STRIBRNY, StupenOdznaku::ZLATY];
    }

    private function getJednotka(int $pocet): string
    {
        return TvarPodlePoctu::getTvar($pocet, ...$this->definice->jednotka);
    }
}
