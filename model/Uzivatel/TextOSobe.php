<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Web\BezpecneHtml;

/**
 * Text medailonku „o sobě“ česky a anglicky (Markdown, jak ho autor napsal), zveřejněný (`medailonky`) i čekající
 * na schválení (`medailonky_ke_schvaleni`). Vypravěči vedou hry česky i anglicky a zahraniční vypravěč napíše třeba
 * jen anglicky, proto může být vyplněný kterýkoli z obou textů.
 *
 * Který text web ukáže, rozhoduje jen @see getJazykNaWebu(): text v jazyce stránky, když je vyplněný, jinak ten druhý.
 * HTML jde vždy přes @see BezpecneHtml (píše ho vypravěč sám), typografie (uvozovky) je podle jazyka textu.
 */
final class TextOSobe
{
    public readonly string $cesky;
    public readonly string $anglicky;

    public function __construct(?string $cesky, ?string $anglicky)
    {
        $this->cesky = (string) $cesky;
        $this->anglicky = (string) $anglicky;
    }

    public function getMarkdown(Jazyk $jazyk): string
    {
        return match ($jazyk) {
            Jazyk::CESTINA    => $this->cesky,
            Jazyk::ANGLICTINA => $this->anglicky,
        };
    }

    /**
     * Prázdný = jen bílé znaky (formulář adminu ukládá prázdný řetězec, sloupec anglického textu může být i NULL)
     */
    public function maText(Jazyk $jazyk): bool
    {
        return trim($this->getMarkdown($jazyk)) !== '';
    }

    public function isPrazdny(): bool
    {
        foreach (Jazyk::cases() as $jazyk) {
            if ($this->maText($jazyk)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Jazyk textu, který web ukáže na stránce v jazyce $jazykStranky (výchozí je jazyk požadavku): ten jazyk, když v něm
     * text je, jinak čeština, jinak kterýkoli další vyplněný (zahraniční vypravěč napíše třeba jen anglicky). Null, když
     * vypravěč nenapsal nic.
     */
    public function getJazykNaWebu(?Jazyk $jazykStranky = null): ?Jazyk
    {
        foreach ([$jazykStranky ?? AktualniJazyk::jazyk(), Jazyk::vychozi(), ...Jazyk::cases()] as $jazyk) {
            if ($this->maText($jazyk)) {
                return $jazyk;
            }
        }

        return null;
    }

    /**
     * HTML textu, který web ukáže na stránce v jazyce $jazykStranky (@see getJazykNaWebu()); prázdné, když není žádný.
     * Kontejner, do kterého jde, má mít atribut @see getAtributLang().
     */
    public function getHtmlNaWebu(?Jazyk $jazykStranky = null): string
    {
        $jazyk = $this->getJazykNaWebu($jazykStranky);

        return $jazyk === null
            ? ''
            : $this->getHtml($jazyk);
    }

    /**
     * HTML textu v daném jazyce, bez náhrady druhým jazykem (náhledy v Nastavení a ve schvalování). Typografie podle
     * jazyka textu.
     */
    public function getHtml(Jazyk $jazykTextu): string
    {
        return BezpecneHtml::zMarkdownu($this->getMarkdown($jazykTextu), $jazykTextu);
    }

    /**
     * ` lang="…"` pro kontejner textu z @see getHtmlNaWebu(), nebo prázdné. Atribut dostane text v jiném jazyce, než je
     * stránka (česká náhrada pod /en/, anglický text na české stránce), a navíc každý nečeský text: obsah kolem může
     * být česky i na anglické stránce (nepřeložená stránka z CMS s widgetem vypravěčů je v `<div lang="cs">`).
     */
    public function getAtributLang(?Jazyk $jazykStranky = null): string
    {
        $jazykStranky ??= AktualniJazyk::jazyk();
        $jazyk = $this->getJazykNaWebu($jazykStranky);
        if ($jazyk === null || ($jazyk === $jazykStranky && $jazyk->jeVychozi())) {
            return '';
        }

        return ' lang="' . $jazyk->value . '"';
    }

    /**
     * Stejné texty po sjednocení konců řádků a okrajů (@see MedailonekKeSchvaleni::normalizujText()): text z adminu má
     * konce řádků \r\n, z Nastavení přijde sjednocený
     */
    public function isStejnyJako(self $jiny): bool
    {
        foreach (Jazyk::cases() as $jazyk) {
            if (MedailonekKeSchvaleni::normalizujText($this->getMarkdown($jazyk))
                !== MedailonekKeSchvaleni::normalizujText($jiny->getMarkdown($jazyk))
            ) {
                return false;
            }
        }

        return true;
    }
}
