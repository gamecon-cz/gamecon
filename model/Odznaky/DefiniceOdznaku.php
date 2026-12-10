<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\Aktivita\TypAktivity;

/**
 * Předpis jednoho odznaku: texty, prahy stupňů a jak se z historie uživatele spočítá jeho hodnota.
 * Seznam všech předpisů je v {@see KatalogOdznaku}.
 */
readonly class DefiniceOdznaku
{
    /**
     * @param list<int>                              $prahy    vzestupně; tři prahy = bronzový, stříbrný, zlatý, jeden práh = odznak bez stupňů
     * @param \Closure(SouhrnUcasti): int            $hodnota
     * @param array{0: string, 1: string, 2: string} $jednotka čeho ještě kolik chybí, ve 4. pádu
     *                                                         pro 1, 2 až 4 a 5 a víc („aktivitu“, „aktivity“, „aktivit“)
     * @param bool                                   $legacy   už ho nejde získat ani v něm postoupit
     * @param TypAktivity|null                       $linie    linie, ke které se odznak váže
     * @param bool                                   $vTipech  smí se nabízet v tipech „ještě N do dalšího stupně“; ne u odznaků za nejlepší ročník
     *                                                         a za řadu ročníků, kde se chybějící kus nedá jen tak přičíst k tomu, co už uživatel má
     */
    public function __construct(
        public string $kod,
        public string $nazev,
        public string $popis,
        public KategorieOdznaku $kategorie,
        public array $prahy,
        public \Closure $hodnota,
        public array $jednotka,
        public bool $legacy = false,
        public ?TypAktivity $linie = null,
        public bool $vTipech = true,
    ) {
        if (! in_array(count($prahy), [1, 3], true)) {
            throw new \LogicException("Odznak '{$kod}' má mít jeden práh, nebo tři");
        }
        $serazene = $prahy;
        sort($serazene);
        if ($serazene !== $prahy || count(array_unique($prahy)) !== count($prahy) || $prahy[0] < 1) {
            throw new \LogicException("Prahy odznaku '{$kod}' mají být kladné a růst");
        }
    }
}
