<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\Aktivita\TypAktivity;

/**
 * Tip, co na GameConu zkusit příště. Text je prostý text, stránka si ho escapuje sama.
 */
readonly class Tip
{
    public function __construct(
        private TypTipu $typ,
        private string $text,
        private ?Odznak $odznak = null,
        private ?TypAktivity $linie = null,
    ) {
    }

    public function getTyp(): TypTipu
    {
        return $this->typ;
    }

    public function getText(): string
    {
        return $this->text;
    }

    /**
     * Odznak, ke kterému tip vede; u nové linie je to odznak té linie
     */
    public function getOdznak(): ?Odznak
    {
        return $this->odznak;
    }

    /**
     * Linie, na kterou tip zve; jen u tipu na novou linii a u odznaku linie
     */
    public function getLinie(): ?TypAktivity
    {
        return $this->linie;
    }

    /**
     * URL linie relativně ke kořeni webu (např. „rpg“), null když tip na žádnou linii neodkazuje
     */
    public function getUrl(): ?string
    {
        return $this->linie?->url();
    }
}
