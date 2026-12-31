<?php

use Gamecon\Cas\DateTimeCz;
use Gamecon\Aktivita\Aktivita;
use Gamecon\XTemplate\XTemplate;

/**
 * Začátek aktivit, který vybírátko během GC předvolí: s $pred poslední začátek, který už nastal
 * (aktivity po čtvrthodinách začínají i během hodiny), bez něj poslední začátek ne pozdější
 * než nejbližší celá hodina. Když žádný takový není, první začátek vůbec.
 *
 * @param DateTimeInterface[] $zacatkyAktivit řazené od nejstarších
 */
function _casyPredvolenyZacatek(array $zacatkyAktivit, DateTimeInterface $ted, bool $pred): ?DateTimeInterface
{
    $chtenyZacatek = DateTimeCz::createFromInterface($ted);
    if (!$pred) {
        $chtenyZacatek = $chtenyZacatek->zaokrouhlitNaHodinyNahoru();
    }
    $posledniVhodnyZacatek = null;
    foreach ($zacatkyAktivit as $zacatekAktivity) {
        if ($posledniVhodnyZacatek && $zacatekAktivity > $chtenyZacatek) {
            break; // začátky jsou řazené, pozdější už vhodný nebude
        }
        $posledniVhodnyZacatek = $zacatekAktivity;
    }

    return $posledniVhodnyZacatek;
}

/**
 * Vhackovaný code snippet na zobrazení vybírátka času
 * @param null|DateTimeCz $zacatekDt do tohoto se přiřadí vybraný čas začátku aktivit
 * @param bool $pred true předvolí během GC poslední začátek, který už nastal, false poslední začátek do nejbližší celé hodiny
 * @return string html kód vybírátka
 */
function _casy(&$zacatekDt, bool $pred = false) {

    $t = new XTemplate(__DIR__ . '/_casy.xtpl');

    $ted = new DateTimeCz();
//  $ted = (new DateTimeCz(PROGRAM_DO))->modify('-1 day'); // pro testovani "probihajiciho" Gamecon
    $t->assign('datum', $ted->format('j.n.'));
    $t->assign('casAktualni', $ted->format('H:i:s'));

    $zacatkyAktivit = Aktivita::zacatkyAktivit(new DateTimeCz(PROGRAM_OD), new DateTimeCz(PROGRAM_DO), 0, ['zacatek']);

    $vybrany = null;
    if (get('cas')) {
        // čas zvolený manuálně
        try {
            $vybrany = new DateTimeCz(get('cas'));
        } catch (Throwable $throwable) {
            $t->assign('chybnyCas', htmlspecialchars((string) get('cas'), ENT_QUOTES));
            $t->parse('casy.chybaCasu');
        }
    } elseif (new DateTime(PROGRAM_OD) <= $ted && $ted <= (new DateTime(PROGRAM_DO))->setTime(23, 59, 59)) {
        // nejspíš GC právě probíhá, čas předvolit automaticky
        $posledniVhodnyZacatek = _casyPredvolenyZacatek($zacatkyAktivit, $ted, $pred);
        if ($posledniVhodnyZacatek) {
            $vybrany = $posledniVhodnyZacatek;
            $t->parse('casy.casAuto');
        }
    } else { // zvolíme první cas, ve kterém je nějaká aktivita
        /** @var DateTimeCz $prvniZacatek */
        $prvniZacatek = reset($zacatkyAktivit);
        if ($prvniZacatek) {
            $vybrany = $prvniZacatek;
            $t->parse('casy.casAutoPrvni');
        }
    }

    if ($zacatkyAktivit) {
        foreach ($zacatkyAktivit as $zacatek) {
            // aktivity začínají i po čtvrthodinách a filtr hledá přesný začátek, takže čas i s minutami
            $t->assign('cas', $zacatek->format('l H:i'));
            $t->assign('val', $zacatek->format('Y-m-d H:i'));
            $t->assign('sel', $vybrany && $vybrany->format('Y-m-d H:i') === $zacatek->format('Y-m-d H:i') ? 'selected' : '');
            $t->parse('casy.vyberCasu.cas');
        }
        $t->parse('casy.vyberCasu');
    } else {
        $t->parse('casy.zadnyCas');
    }

    $zacatekDt = $vybrany
        ? clone $vybrany
        : null;

    $t->parse('casy');
    return $t->text('casy');

}
