<?php

/**
 * @var Uzivatel|null|void $u
 * @var Uzivatel|null|void $uPracovni
 * @var \Gamecon\Vyjimkovac\Vyjimkovac $vyjimkovac
 * @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni
 */

use Gamecon\Uzivatel\SqlStruktura\UzivateleHodnotySqlStruktura as Sql;
use Gamecon\Uzivatel\ZpusobZobrazeniNaWebu;

if (post('zmenitUdaj') && $uPracovni) {
    // jen pole, která formulář nabízí, jinak by šlo přepsat kterýkoli sloupec uživatele
    $udaje = array_intersect_key((array)post('udaj'), array_flip([
        Sql::LOGIN_UZIVATELE,
        Sql::ZPUSOB_ZOBRAZENI_NA_WEBU,
        Sql::JMENO_UZIVATELE,
        Sql::PRIJMENI_UZIVATELE,
        Sql::POHLAVI,
        Sql::ULICE_A_CP_UZIVATELE,
        Sql::MESTO_UZIVATELE,
        Sql::PSC_UZIVATELE,
        Sql::TELEFON_UZIVATELE,
        Sql::DATUM_NAROZENI,
        Sql::EMAIL1_UZIVATELE,
        Sql::TYP_DOKLADU_TOTOZNOSTI,
        Sql::OP,
        Sql::STATNI_OBCANSTVI,
        'kontrola',
    ]));
    foreach ($udaje as $klic => $hodnota) {
        // formulář posílá všechna pole, dřív uložená hodnota proto nesmí zablokovat úpravu ostatních
        if (!is_string($hodnota)
            || (strpbrk($hodnota, '<>') !== false
                && $hodnota !== (string)($klic === Sql::OP ? $uPracovni->cisloOp() : ($uPracovni->rawDb()[$klic] ?? '')))
        ) {
            chyba('Údaje nesmí obsahovat znaky < a >.');
        }
    }
    if ($udaje['op'] ?? null) {
        $uPracovni->cisloOp($udaje['op']);
        unset($udaje['op']);
    }
    if (isset($udaje['kontrola'])) {
        $uPracovni->nastavZkontrolovaneUdaje($u, (bool)$udaje['kontrola']);
        unset($udaje['kontrola']);
    }
    if (isset($udaje[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU])) {
        $udaje[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU]
            = ZpusobZobrazeniNaWebu::zHodnoty($udaje[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU])->value;
    }
    $zmeniloSeJmenoNaWebu = Uzivatel::zmeniloSeJmenoNaWebu($uPracovni, $udaje);
    $udajeBylyUlozeny = false;
    try {
        if ($udaje !== []) {
            Uzivatel::zalogujZmenuOsobnichUdaju(
                $uPracovni->id(),
                $udaje,
                $uPracovni->rawDb(),
                $u?->id(),
                'admin-osobni-udaje',
            );
            dbUpdate('uzivatele_hodnoty', $udaje, ['id_uzivatele' => $uPracovni->id()]);
            $udajeBylyUlozeny = true;
        }
    } catch (DbDuplicateEntryException $e) {
        if ($e->key() === 'email1_uzivatele') {
            chyba('Uživatel se stejným e-mailem již existuje.');
        } else if ($e->key() === 'login_uzivatele') {
            chyba('Uživatel se stejným e-mailem již existuje.');
        } else {
            chyba('Uživatel se stejným údajem již existuje.');
        }
    } catch (Exception $e) {
        $vyjimkovac->zaloguj($e);
        chyba('Došlo k neočekávané chybě.');
    }
    if ($udajeBylyUlozeny && $zmeniloSeJmenoNaWebu) {
        Uzivatel::invalidujProgramCacheJeLiVypravecem($uPracovni->id());
    }

    $uPracovni->otoc();

    if ($uPracovni->maZkontrolovaneUdaje()) {
        $maObjednaneUbytovani = $uPracovni->shop()->ubytovani()->maObjednaneUbytovani();
        $chybejiciUdaje       = $uPracovni->chybejiciUdaje(Uzivatel::povinneUdajeProRegistraci($maObjednaneUbytovani));
        if (count($chybejiciUdaje) > 0) {
            $uPracovni->nastavZkontrolovaneUdaje($u, false);
            $uPracovni->uloz();
            varovani('Uživatel nemá kompletní údaje. Potvrzení že měl údaje zkontrolované bylo zrušeno. Oprav údaje a zkontroluj je znovu.');
        }
    }

    back();
}
