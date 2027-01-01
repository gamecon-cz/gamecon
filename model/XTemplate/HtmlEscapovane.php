<?php

declare(strict_types=1);

namespace Gamecon\XTemplate;

/**
 * Obal objektu pro šablonu, která jeho metody volá sama ({uzivatel.nick}) a XTemplate nic neescapuje.
 * Escapují se jen texty, které si vyplňuje uživatel; ostatní metody smějí vracet HTML.
 */
class HtmlEscapovane
{
    private const TEXTY_OD_UZIVATELE = [
        'adresa', 'cisloop', 'jmenonick', 'jmenovolitelnynick', 'krestnijmeno', 'login', 'mail', 'nick',
        'poznamka', 'telefon',
    ];

    public function __construct(
        private readonly object $objekt,
    ) {
    }

    public function __call(string $metoda, array $argumenty): mixed
    {
        $vysledek = $this->objekt->{$metoda}(...$argumenty);

        return is_string($vysledek) && in_array(strtolower($metoda), self::TEXTY_OD_UZIVATELE, true)
            ? htmlspecialchars($vysledek, ENT_QUOTES)
            : $vysledek;
    }
}
