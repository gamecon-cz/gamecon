<?php

declare(strict_types=1);

use Gamecon\Uzivatel\HromadneOdhlaseniNeplaticu;
use Gamecon\Uzivatel\Exceptions\NevhodnyCasProHromadneOdhlasovani;
use Gamecon\Uzivatel\Exceptions\VlnaAktivitUzBylaOtevrena;
use Gamecon\Cron\CronErrorNotifier;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablony;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Logger\Zaznamnik;
use Gamecon\Report\BfgrReport;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;

/** @var bool $znovu */

require_once __DIR__ . '/../_cron_zavadec.php';

$cronNaCas = require __DIR__ . '/../_cron_na_cas.php';
if (!$cronNaCas) {
    return;
}

set_time_limit(30);

global $systemoveNastaveni;

$hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu($systemoveNastaveni);

/**
 * Odhlášení naplánované před vlnou aktivit se nespustilo, protože vlna už je otevřená (Trello 1464).
 * Neplatiči tak zůstali přihlášení a CFO to musí vědět. Pošleme to jednou, ne každou hodinu, kdy cron znovu narazí.
 * Chyba odeslání se nesmí propsat ven: v `_cron_job.php` by přeskočila aktivaci vlny, která běží hned po tomhle jobu.
 */
$oznamCfoPreskoceniOdhlaseni = static function (
    VlnaAktivitUzBylaOtevrena $vlnaAktivitUzBylaOtevrena,
) use ($systemoveNastaveni, $hromadneOdhlaseniNeplaticu, $znovu): void {
    try {
        $hromadneOdhlasovaniKdy = $systemoveNastaveni->nejblizsiHromadneOdhlasovaniKdy();
        if (!$znovu || $systemoveNastaveni->jsmeNaOstre()) {
            $cfoNotifikovanKdy = $hromadneOdhlaseniNeplaticu->cfoNotifikovanOPreskoceniHromadnehoOdhlaseniKdy($hromadneOdhlasovaniKdy);
            if ($cfoNotifikovanKdy) {
                logs("E-mail pro CFO o neprovedeném hromadném odhlášení už byl odeslán {$cfoNotifikovanKdy->format(DateTimeCz::FORMAT_DB)}");

                return;
            }
        }

        $druheOdhlasovani = $systemoveNastaveni->druheHromadneOdhlasovani();
        (new EmailoveSablony($systemoveNastaveni))
            ->vytvorMail(KodEmailoveSablonyEnum::CFO_ODHLASENI_NEPLATICU_PRESKOCENO, [
                'duvod'             => $vlnaAktivitUzBylaOtevrena->getMessage(),
                'druhe_odhlasovani' => $druheOdhlasovani->format('l') . ' ' . $druheOdhlasovani->formatCasZacatekUdalosti(),
            ])
            ->adresati(array_values(array_unique([...(Uzivatel::cfosEmaily() ?: ['info@gamecon.cz']), 'it@gamecon.cz'])))
            ->odeslat();

        $hromadneOdhlaseniNeplaticu->zalogujNotifikovaniCfoOPreskoceniHromadnehoOdhlaseni(
            $hromadneOdhlasovaniKdy,
            Uzivatel::zId(Uzivatel::SYSTEM),
        );
        logs('E-mail pro CFO o neprovedeném hromadném odhlášení odeslán');
    } catch (Throwable $chyba) {
        logs("E-mail pro CFO o neprovedeném hromadném odhlášení se nepodařilo odeslat: {$chyba->getMessage()}");
        (new CronErrorNotifier($systemoveNastaveni))
            ->ohlas($chyba, 'e-mail CFO o neprovedeném hromadném odhlášení neplatičů');
    }
};

if (!$znovu || $systemoveNastaveni->jsmeNaOstre()) {
    $odhlaseniProvedenoKdy = $hromadneOdhlaseniNeplaticu->odhlaseniProvedenoKdy();
    if ($odhlaseniProvedenoKdy) {
        $odhlaseniProvedenoKdy = DateTimeCz::createFromInterface($odhlaseniProvedenoKdy);
        logs("Hromadné odhlášení už bylo provedeno {$odhlaseniProvedenoKdy->format(DateTimeCz::FORMAT_DB)}({$odhlaseniProvedenoKdy->relativni()})");
        return;
    }
}

try {
    /** musíme použít @see \Generator::current aby se kód spustil a vyhodnotil se */
    $hromadneOdhlaseniNeplaticu->neplaticiAKategorie()->current();
} catch (VlnaAktivitUzBylaOtevrena $vlnaAktivitUzBylaOtevrena) {
    logs($vlnaAktivitUzBylaOtevrena->getMessage());
    $oznamCfoPreskoceniOdhlaseni($vlnaAktivitUzBylaOtevrena);
    return;
} catch (NevhodnyCasProHromadneOdhlasovani $nevhodnyCasProHromadneOdhlasovani) {
    logs($nevhodnyCasProHromadneOdhlasovani->getMessage());
    return;
}

// abychom neodhlásili nešťastlivce, od kterého dorazili finance chvíli před odhlašováním neplatičů
requireOnceIsolated(__DIR__ . '/../fio_stazeni_novych_plateb.php');

// jistota je jistota
$vynutZalohuDatabaze = true;
require __DIR__ . '/../zaloha_databaze.php';

// set_time_limit(90);
// $bfgrSoubor = tempnam($systemoveNastaveni->cacheDir(), 'bfgr-') . '.xlsx';
// $bfgrReport = new BfgrReport($systemoveNastaveni);
// $bfgrReport->exportuj('xlsx', true, $bfgrSoubor);

$zaznamnik = new Zaznamnik();
try {
    $hromadneOdhlaseniNeplaticu->hromadneOdhlasit(zdrojOdhlaseniZaklad: 'automaticky', zaznamnik: $zaznamnik);
} catch (VlnaAktivitUzBylaOtevrena $vlnaAktivitUzBylaOtevrena) {
    logs($vlnaAktivitUzBylaOtevrena->getMessage());
    $oznamCfoPreskoceniOdhlaseni($vlnaAktivitUzBylaOtevrena);
    return;
} catch (NevhodnyCasProHromadneOdhlasovani $nevhodnyCasProHromadneOdhlasovani) {
    logs($nevhodnyCasProHromadneOdhlasovani->getMessage());
    return;
}
$odhlasenoCelkem = $hromadneOdhlaseniNeplaticu->odhlasenoCelkem();

$zprava     = "Hromadně odhlášeno $odhlasenoCelkem účastníků z GC";
$cfosEmaily = Uzivatel::cfosEmaily();
(new EmailoveSablony($systemoveNastaveni))
    ->vytvorMail(KodEmailoveSablonyEnum::CFO_ODHLASENI_NEPLATICU_PROVEDENO, [
        'pocet'   => $odhlasenoCelkem,
        'zaznamy' => implode(";\n", $zaznamnik->zpravy()),
    ])
    ->adresati($cfosEmaily ?: ['info@gamecon.cz'])
    // ->prilohaSoubor($bfgrSoubor)
    ->odeslat();

logs($zprava);

logs('Email o hromadném odhlášení odeslán');
