<?php

use Gamecon\Aktivita\TypAktivity;
use Gamecon\Uzivatel\PrehledVypravecu;

/** @var Modul $this */
/** @var Url $url */
/** @var \Gamecon\XTemplate\XTemplate $t */
/** @var Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni */

$this->blackarrowStyl(true);
$this->info()->nazev(t('vypraveci.nazev'));
// rozhraní je z katalogu a sekce v jazyce stránky; medailonky mají vlastní `lang`, když je text v jiném jazyce
$this->setObsahPrelozeny(true);

// vypraveci/rpg ukáže jen vypravěče RPG
$vybranaSekce = null;
$urlSekce     = $url->cast(1);
if ($urlSekce !== null) {
    if ($url->cast(2) !== null) {
        throw new Nenalezeno();
    }
    // i linie, ve které zatím nikdo nevede, ať sdílený odkaz nevede na chybu
    $vybranaSekce = current(array_filter(
        TypAktivity::zViditelnych(),
        static fn (TypAktivity $linie) => $linie->url() === $urlSekce,
    )) ?: throw new Nenalezeno();
    $this->info()->nazev(t('vypraveci.nazev_sekce', ['sekce' => mb_ucfirst($vybranaSekce->getNazevVJazyce())]));
    // na telefonu může být vybraná sekce ve filtru mimo obrazovku
    $t->assign('nazevVybraneSekce', htmlspecialchars(mb_ucfirst($vybranaSekce->getNazevVJazyce())));
    $t->parse('vypraveci.nadpisSekce');
}

$prehled = new PrehledVypravecu($systemoveNastaveni->rocnik());

// ročník jako text, číslo by ICU zformátovalo s oddělovačem tisíců
$t->assign('nadpis', htmlspecialchars(t('vypraveci.nadpis', ['rocnik' => (string) $systemoveNastaveni->rocnik()])));

$sekce = $prehled->sekce();
if ($sekce) {
    $t->assign('vsichniAktivni', $vybranaSekce === null ? ' aria-current="page"' : '');
    foreach ($sekce as $linie) {
        $t->assign([
            'urlSekce'     => $linie->url(),
            'nazevSekce'   => htmlspecialchars(mb_ucfirst($linie->getNazevVJazyce())),
            'sekceAktivni' => $linie->url() === $urlSekce ? ' aria-current="page"' : '',
        ]);
        $t->parse('vypraveci.filtr.sekce');
    }
    $t->parse('vypraveci.filtr');
}

$vypraveci = $prehled->vypraveci($vybranaSekce);
foreach ($vypraveci as $vypravec) {
    $oSobe      = $prehled->oSobe($vypravec);
    $nazvySekci = array_map(
        static fn (TypAktivity $linie) => $linie->getNazevVJazyce(),
        $prehled->sekceVypravece($vypravec),
    );
    $t->assign([
        'id'          => $vypravec->id(),
        // kdo fotku nenahrál, má náhradní podle pohlaví
        'fotka'       => $vypravec->fotkaAuto()->kvalita(85)->pokryjOrez(240, 240),
        'jmenoNaWebu' => htmlspecialchars($vypravec->jmenoNaWebu()),
        'sekce'       => htmlspecialchars(mb_ucfirst(implode(', ', $nazvySekci))),
        'oSobe'       => $oSobe,
        // česká náhrada pod /en/ nebo anglický text na české stránce
        'jazykOSobe'  => $prehled->getAtributLangOSobe($vypravec),
    ]);
    if ($nazvySekci) {
        $t->parse('vypraveci.medailonky.vypravec.sekce');
    }
    // prázdný popis by se rozbalil do ničeho
    if ($oSobe !== '') {
        $t->parse('vypraveci.medailonky.vypravec.oSobe');
    }
    $t->parse('vypraveci.medailonky.vypravec');
}
if ($vypraveci) {
    $t->parse('vypraveci.medailonky');
} else {
    $t->assign('zadniVSekci', htmlSVlozkami(
        t('vypraveci.zadni_v_sekci', ['odkaz' => znackaVlozky('odkaz')]),
        ['odkaz' => '<a href="vypraveci">' . htmlspecialchars(t('vypraveci.vsechny_vypravece')) . '</a>'],
    ));
    $t->parse($vybranaSekce ? 'vypraveci.zadniVSekci' : 'vypraveci.zadni');
}
