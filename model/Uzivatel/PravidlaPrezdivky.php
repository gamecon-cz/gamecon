<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

/**
 * Jak smí vypadat přezdívka (login_uzivatele). Platí jen pro novou a měněnou přezdívku,
 * starší přezdívky, které pravidla nesplňují (třeba jen „-“ nebo „...“), zůstávají.
 *
 * - Aspoň jedno písmeno nebo číslice: přezdívka z teček nebo pomlček nejde v seznamech
 *   dohledat ani rozlišit.
 * - Bez „@“: přihlásit se jde přezdívkou i e-mailem, přezdívka s „@“ by se dala splést
 *   s cizím e-mailem.
 *
 * Kontrolu používá registrace a úprava údajů (Uzivatel::registrujUprav) i napovídání
 * volné přezdívky ve formuláři (web/moduly/api/prezdivkaVolna.php), ať hlásí totéž.
 */
final class PravidlaPrezdivky
{
    /**
     * Hláška pro uživatele, nebo null, když přezdívka pravidla splňuje. Prázdnou přezdívku
     * neřeší, tu hlásí volající po svém.
     */
    public static function chybaFormatu(string $prezdivka): ?string
    {
        if (str_contains($prezdivka, '@')) {
            return 'přezdívka nesmí obsahovat zavináč, ať se nedá splést s e-mailem';
        }
        if (! preg_match('/[\p{L}\p{N}]/u', $prezdivka)) {
            return 'přezdívka musí obsahovat aspoň jedno písmeno nebo číslici';
        }

        return null;
    }
}
