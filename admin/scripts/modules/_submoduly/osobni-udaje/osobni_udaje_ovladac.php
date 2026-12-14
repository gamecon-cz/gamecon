<?php

/**
 * @var Uzivatel|null|void $u
 * @var Uzivatel|null|void $uPracovni
 * @var \Gamecon\Vyjimkovac\Vyjimkovac $vyjimkovac
 * @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni
 */

use Gamecon\Uzivatel\SqlStruktura\UzivateleHodnotySqlStruktura as Sql;
use Gamecon\Uzivatel\ZmenaPrezdivkyVAdminu;
use Gamecon\Uzivatel\ZpusobZobrazeniNaWebu;

if (post('zmenitUdaj') && $uPracovni) {
    $udaje = (array)post('udaj');
    // přezdívku kontrolujeme dřív, než se cokoli uloží (číslo dokladu i kontrola údajů se ukládají hned)
    if (array_key_exists(Sql::LOGIN_UZIVATELE, $udaje)) {
        $odeslanaPrezdivka = (string)$udaje[Sql::LOGIN_UZIVATELE];
        $chybaPrezdivky    = ZmenaPrezdivkyVAdminu::chyba($uPracovni, $odeslanaPrezdivka);
        if ($chybaPrezdivky !== null) {
            chyba($chybaPrezdivky);
        }
        if (ZmenaPrezdivkyVAdminu::seZmenila($uPracovni, $odeslanaPrezdivka)) {
            $udaje[Sql::LOGIN_UZIVATELE] = ZmenaPrezdivkyVAdminu::normalizuj($odeslanaPrezdivka);
        } else {
            // nezměněnou přezdívku nepřepisujeme, ať se stará nevyhovující nezmění jen úpravou mezer
            unset($udaje[Sql::LOGIN_UZIVATELE]);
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
            chyba(ZmenaPrezdivkyVAdminu::ZABRANA);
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
