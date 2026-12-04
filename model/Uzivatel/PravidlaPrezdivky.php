<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

/**
 * Jak smí vypadat přezdívka (login_uzivatele) a jak se před kontrolou a uložením upraví. Pravidla platí jen
 * pro novou a měněnou přezdívku, starší přezdívky, které je nesplňují (třeba jen „-“ nebo „...“), zůstávají.
 *
 * - Aspoň jedno písmeno nebo číslice: přezdívka z teček nebo pomlček nejde v seznamech
 *   dohledat ani rozlišit.
 * - Bez „@“: přihlásit se jde přezdívkou i e-mailem, přezdívka s „@“ by se dala splést
 *   s cizím e-mailem.
 * - Nejvýš MAX_DELKA znaků, víc se do sloupce nevejde.
 *
 * Úpravu i pravidla používá registrace a úprava údajů (Uzivatel::registrujUprav) i napovídání
 * volné přezdívky ve formuláři (KontrolaVolnePrezdivky), ať hlásí totéž.
 */
final class PravidlaPrezdivky
{
    public const int MAX_DELKA = 255;

    /**
     * Neviditelné znaky, které normalizuj() odstraní: Unicode Default_Ignorable_Code_Point (výpis z DerivedCoreProperties,
     * IntlChar na ostré nemusí být), znaky pro interlineární poznámky a prázdný znak Braillova písma (ten mezi
     * Default_Ignorable není, ale je stejně prázdný).
     *
     * Kolace utf8mb4_czech_ci (UCA 4.0.0) část z nich neignoruje, „Drak“ s nimi by tak byla jiná přezdívka než „Drak“,
     * na pohled stejná: měkký spojovník, arabská značka písmene, izoláty směru textu, výplně Hangul (Unicode je navíc
     * vede jako písmena, samy by splnily „aspoň jedno písmeno“) a všechno mimo základní rovinu (variation selectory
     * 17–256, tagy, znaky pro hudební zápis), tomu dává UCA 4.0.0 stejnou váhu. Řízení směru textu kolace ignoruje,
     * umí ale přezdívku zobrazit pozpátku. Ověřeno v MariaDB 10.11.
     *
     * Zůstávají spojovače U+200C a U+200D (perština, indická písma, složená emoji) a variation selectory 1–16
     * (emoji jako obrázek, ne text): písma je potřebují a kolace je ignoruje, kolizi tak odmítne už unikátní klíč.
     * Tagy mizí, vlajky částí země (Skotsko) se tak rozpadnou na černou vlajku; u přezdívky to nevadí.
     */
    private const string NEVIDITELNE_ZNAKY = '/[\x{00AD}\x{034F}\x{061C}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}'
        . '\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{2800}\x{3164}\x{FEFF}\x{FFA0}\x{FFF0}-\x{FFFB}'
        . '\x{1BCA0}-\x{1BCA3}\x{1D173}-\x{1D17A}\x{E0000}-\x{E0FFF}]/u';

    /**
     * Zavináč a jeho tvary, které kolace bere jako zavináč: přezdívka „jan＠example.com“ by se v databázi rovnala
     * e-mailu jan@example.com (zabrala by ho při registraci a napovídání by prozradilo starou přezdívku-e-mail).
     */
    private const string ZAVINAC = '/[@\x{FE6B}\x{FF20}]/u';

    /**
     * Ořízne a sloučí mezery včetně Unicode (nezlomitelná a jiné, PHP \s bez /u zná jen ASCII) a odstraní
     * neviditelné znaky. Kolace by nezlomitelnou mezeru na začátku brala jako jiný znak, „ Drak“ by tak šlo
     * zaregistrovat vedle „Drak“. Neplatné UTF-8 dá prázdnou přezdívku.
     */
    public static function normalizuj(string $prezdivka): string
    {
        $bezNeviditelnych = preg_replace(self::NEVIDITELNE_ZNAKY, '', $prezdivka);
        if ($bezNeviditelnych === null) {
            return '';
        }

        return trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $bezNeviditelnych));
    }

    /**
     * Hláška pro uživatele, nebo null, když přezdívka pravidla splňuje. Čeká přezdívku už po normalizuj().
     * Prázdnou přezdívku neřeší, tu hlásí volající po svém.
     */
    public static function chybaFormatu(string $prezdivka): ?string
    {
        if (mb_strlen($prezdivka) > self::MAX_DELKA) {
            return 'přezdívka může mít nejvýš ' . self::MAX_DELKA . ' znaků';
        }
        if (preg_match(self::ZAVINAC, $prezdivka)) {
            return 'přezdívka nesmí obsahovat zavináč, ať se nedá splést s e-mailem';
        }
        if (! preg_match('/[\p{L}\p{N}]/u', $prezdivka)) {
            return 'přezdívka musí obsahovat aspoň jedno písmeno nebo číslici';
        }

        return null;
    }
}
