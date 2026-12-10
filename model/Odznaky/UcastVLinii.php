<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\Aktivita\TypAktivity;

/**
 * Kolik toho uživatel odehrál v jedné programové linii (typu aktivit).
 */
readonly class UcastVLinii
{
    /**
     * @param list<int> $rocniky vzestupně
     */
    public function __construct(
        private TypAktivity $linie,
        private int $pocetAktivit,
        private float $pocetHodin,
        private array $rocniky,
    ) {
    }

    public function getLinie(): TypAktivity
    {
        return $this->linie;
    }

    public function getIdLinie(): int
    {
        return $this->linie->id();
    }

    public function getNazev(): string
    {
        return (string) $this->linie->nazev();
    }

    public function getPocetAktivit(): int
    {
        return $this->pocetAktivit;
    }

    public function getPocetHodin(): int
    {
        return (int) round($this->pocetHodin);
    }

    /**
     * @return list<int> ročníky, ve kterých byl na aktivitě linie, vzestupně
     */
    public function getRocniky(): array
    {
        return $this->rocniky;
    }

    /**
     * Linie už není v menu webu nebo není aktivní, nová účast v ní nepřibude
     */
    public function isLegacy(): bool
    {
        return KatalogOdznaku::isLinieLegacy($this->linie);
    }
}
