<?php

/**
 * Stránka pro registraci a úpravu registračních údajů.
 *
 * Pokud je uživatel přihlášen, stránka vždycky slouží jen k úpravě. Pokud
 * uživatel přihlášen není, slouží vždy k registraci a poslání dál na přihlášku
 * na GC (pokud reg jede).
 *
 * Pokud uživatel není přihlášen a zkusí se přihlásit na GC, přihláška ho pošle
 * právě sem.
 */

use Gamecon\Uzivatel\MedailonekVNastaveni;
use Gamecon\Uzivatel\Registrace;

/** @var Uzivatel|null $u */
/** @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni */

$this->blackarrowStyl(true);
$this->bezPaticky(true);
$this->info()->nazev('Registrace');

$registrace = new Registrace($systemoveNastaveni, $u);
// vypravěč si tu upraví medailonek, který web ukazuje na jeho stránce /<id>
$medailonek = $u
    ? new MedailonekVNastaveni($u, $systemoveNastaveni->rocnik())
    : null;

// nápověda, jestli je přezdívka volná, Registrace::inputPrezdivky()
$this->pridejJsSoubor(__DIR__ . '/../soubory/kontrola-prezdivky.js');

if ($u) {
    // čtečka QR kódu pro přihlášení jiného zařízení, Registrace::zobrazHtml()
    $this->pridejJsSoubor(__DIR__ . '/../soubory/ctecka-qr.js');
}

$registrace->zpracujRegistraci();
$registrace->zpracujUpravu();
$registrace->zpracujOdhlaseniOstatnichZarizeni();
$medailonek?->zpracujPost();

$registrace->zobrazHtml($medailonek?->getHtml() ?? '');
