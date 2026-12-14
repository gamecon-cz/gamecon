<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

/**
 * Kontrola přezdívky (login_uzivatele), kterou mění admin v osobních údajích na infopultu
 * (admin/scripts/modules/_submoduly/osobni-udaje/osobni_udaje_ovladac.php). Ten zapisuje
 * přímo do uzivatele_hodnoty, mimo Uzivatel::registrujUprav, proto tu platí stejná pravidla
 * jako tam: prázdná, zabraná a PravidlaPrezdivky::chybaFormatu() neprojde.
 *
 * Pravidla platí jen pro změněnou přezdívku. Nezměněná je ta, která se po ořezání a sloučení
 * mezer bajtově shoduje se stejně upravenou uloženou (velikost písmen rozhoduje), takže se
 * starou nevyhovující přezdívkou (třeba „-“) jdou uložit ostatní údaje.
 */
final class ZmenaPrezdivkyVAdminu
{
    public const PRAZDNA = 'Přezdívka nesmí být prázdná.';
    public const ZABRANA = 'Přezdívka už je zabraná, vyber prosím jinou.';

    public static function normalizuj(string $prezdivka): string
    {
        return preg_replace('/\s+/', ' ', trim($prezdivka));
    }

    public static function seZmenila(
        \Uzivatel $uzivatel,
        string $odeslanaPrezdivka,
    ): bool {
        return self::normalizuj($odeslanaPrezdivka)
               !== self::normalizuj($uzivatel->login());
    }

    /**
     * Hláška pro admina, nebo null, když se přezdívka nezměnila nebo jde uložit.
     */
    public static function chyba(
        \Uzivatel $uzivatel,
        string $odeslanaPrezdivka,
    ): ?string {
        if (! self::seZmenila($uzivatel, $odeslanaPrezdivka)) {
            return null;
        }
        $prezdivka = self::normalizuj($odeslanaPrezdivka);
        if ($prezdivka === '') {
            return self::PRAZDNA;
        }
        $chybaFormatu = PravidlaPrezdivky::chybaFormatu($prezdivka);
        if ($chybaFormatu !== null) {
            return mb_strtoupper(mb_substr($chybaFormatu, 0, 1)) . mb_substr($chybaFormatu, 1) . '.';
        }
        // zNicku hledá podle kolace sloupce, najde tedy i vlastní přezdívku jinak velkými písmeny
        $drzitel = \Uzivatel::zNicku($prezdivka);
        if ($drzitel !== null && $drzitel->id() !== $uzivatel->id()) {
            return sprintf(
                'Přezdívka už je zabraná, má ji %s (ID %d).',
                $drzitel->celeJmeno() ?: 'jiný uživatel',
                $drzitel->id(),
            );
        }

        return null;
    }
}
