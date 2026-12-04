<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

/**
 * Napovídání ve formuláři registrace a úpravy údajů, jestli je přezdívka volná
 * (web/moduly/api/prezdivkaVolna.php). Odeslání formuláře nikdy neblokuje, to rozhoduje
 * až Uzivatel::registrujUprav().
 *
 * Existenci přezdívky to neskrývá: prozradí ji i odeslání registrace („přezdívka už je zabraná“), které
 * limit nemá a jedno vyřešení Altchy přijme opakovaně až do jeho expirace (docs/generated/obnova-hesla.md).
 * Napovídání se jen nesmí stát nejlevnější cestou, jak přezdívky zjišťovat hromadně, proto:
 * - hledá jen podle přezdívky, nikdy podle e-mailu,
 * - dotazy z jednoho rozsahu IP omezuje limitem (tabulka prezdivka_dotaz_log).
 *
 * Dotaz se zapíše dřív, než se spočítá limit, a počítá se do něj i on: souběžné dotazy tak
 * vidí všechny, které se zapsaly před nimi (stejně jako {@see ObnovaHeslaLog}). Odmítnutý se
 * hned smaže, aby vytrvalý bot nemohl tabulku plnit bez omezení (stejně jako
 * {@see PrihlaseniQrKodem::zaloz()}). Čas měří databáze (NOW()).
 */
class KontrolaVolnePrezdivky
{
    public const string STAV_VOLNA = 'volna';
    public const string STAV_ZABRANA = 'zabrana';
    public const string STAV_NEPLATNA = 'neplatna';
    public const string STAV_OMEZENO = 'omezeno';

    /**
     * Kolik dotazů přijme jeden rozsah IP za OKNO_MINUT. Za jednou IPv4 může být celá síť (wifi na
     * festivalu, škola, mobilní operátor za sdílenou adresou) a jeden člověk při psaní přezdívky pošle
     * zhruba 2 až 6 dotazů; po vyčerpání nápověda zmizí všem v síti (odeslání to neovlivní). Hromadné
     * zjišťování to pořád zpomalí víc než odeslání registrace, které limit nemá.
     */
    public const int MAX_DOTAZU_Z_IP = 150;
    public const int OKNO_MINUT = 10;

    /**
     * Dotazy slouží jen k limitu, který počítá posledních OKNO_MINUT, a IP adresy nemají
     * zůstávat v databázi déle, než je potřeba.
     */
    public const int UCHOVAVAT_DNI = 1;

    /**
     * Kolik starých dotazů smaže jeden nový.
     */
    private const int UKLID_NAJEDNOU = 100;

    /**
     * Neplatná přezdívka se do limitu nepočítá a databáze se kvůli ní neptá: z formátu se nic
     * o existujících účtech nezjistí.
     *
     * @param \Uzivatel|null $prihlaseny jeho vlastní přezdívka je pro něj volná
     * @param string         $ip         adresa klienta, limit se počítá po jejím rozsahu
     *
     * @return array{stav: string, hlaska: string|null, httpKod: int}
     */
    public function zkontroluj(
        string $prezdivka,
        ?\Uzivatel $prihlaseny,
        string $ip,
    ): array {
        // stejně jako Uzivatel::registrujUprav() před kontrolou a uložením
        $prezdivka = PravidlaPrezdivky::normalizuj($prezdivka);
        // „0“ registrace bere jako prázdnou (empty() v Uzivatel::registrujUprav()), napovídání nesmí říct, že je volná
        if ($prezdivka === '' || $prezdivka === '0') {
            return self::vysledek(self::STAV_NEPLATNA, 'vyber si prosím přezdívku');
        }
        // Po úpravě stejná jako jeho uložená: odeslání ji vezme jako nezměněnou a nechá mu ji (i starou nevyhovující,
        // i starou s neviditelným znakem, kterou by jinak našel u někoho jiného), nic o cizích účtech neprozradí.
        if ($prihlaseny !== null && $prezdivka === PravidlaPrezdivky::normalizuj($prihlaseny->login())) {
            return self::vysledek(self::STAV_VOLNA, null);
        }
        $chybaFormatu = PravidlaPrezdivky::chybaFormatu($prezdivka);
        if ($chybaFormatu !== null) {
            return self::vysledek(self::STAV_NEPLATNA, $chybaFormatu);
        }

        $idDotazu = $this->zaznamenej($ip);
        if ($this->isPrekrocenLimitIp($idDotazu)) {
            dbQuery(<<<'SQL'
DELETE FROM prezdivka_dotaz_log
WHERE id = $0
SQL,
                [
                    0 => $idDotazu,
                ],
            );

            return self::vysledek(self::STAV_OMEZENO, null, 429);
        }
        $this->uklid();

        $majitel = \Uzivatel::zNicku($prezdivka);

        return $majitel === null || ($prihlaseny !== null && $majitel->id() === $prihlaseny->id())
            ? self::vysledek(self::STAV_VOLNA, null)
            : self::vysledek(self::STAV_ZABRANA, null);
    }

    private function zaznamenej(string $ip): int
    {
        dbQuery(<<<'SQL'
INSERT INTO prezdivka_dotaz_log(ip)
VALUES ($0)
SQL,
            [
                0 => $ip,
            ],
        );

        return (int) dbInsertId();
    }

    /**
     * Počítá dotazy ze stejného rozsahu IP jako $idDotazu, i jej samotný. Rozsah je generovaný
     * sloupec ip_rozsah, stejný jako u obnovy hesla ({@see ObnovaHeslaLog::jePrekrocenLimitIp()}).
     */
    private function isPrekrocenLimitIp(int $idDotazu): bool
    {
        $pocet = dbOneCol(<<<'SQL'
SELECT COUNT(*)
FROM prezdivka_dotaz_log
WHERE ip_rozsah = (
        SELECT ip_rozsah
        FROM prezdivka_dotaz_log
        WHERE id = $0
    )
    AND kdy > NOW() - INTERVAL $1 MINUTE
SQL,
            [
                0 => $idDotazu,
                1 => self::OKNO_MINUT,
            ],
        );

        return (int) $pocet > self::MAX_DOTAZU_Z_IP;
    }

    private function uklid(): void
    {
        dbQuery(<<<'SQL'
DELETE FROM prezdivka_dotaz_log
WHERE kdy < NOW() - INTERVAL $0 DAY
LIMIT $1
SQL,
            [
                0 => self::UCHOVAVAT_DNI,
                1 => self::UKLID_NAJEDNOU,
            ],
        );
    }

    /**
     * @return array{stav: string, hlaska: string|null, httpKod: int}
     */
    private static function vysledek(
        string $stav,
        ?string $hlaska,
        int $httpKod = 200,
    ): array {
        return [
            'stav'    => $stav,
            'hlaska'  => $hlaska,
            'httpKod' => $httpKod,
        ];
    }
}
