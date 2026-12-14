<?php

use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaKontrola;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Web\PrehledPrekladu;
use Gamecon\Web\StavPrekladuStranek;
use Gamecon\XTemplate\XTemplate;

/**
 * Co na anglickém webu chybí nebo zastaralo
 *
 * nazev: Překlady
 * ikona: language
 * pravo: 105
 */

$prehledPrekladu = new PrehledPrekladu(new StavPrekladuStranek(), new EmailovaSablonaRepository());

$t = new XTemplate(__DIR__ . '/preklady.xtpl');

$vypisStranky = static function (StavPrekladu $stav, string $blok) use ($prehledPrekladu, $t): void {
    $stranky = $prehledPrekladu->getStranky($stav);
    foreach ($stranky as $stranka) {
        $t->assign([
            'url'   => htmlspecialchars((string)$stranka->url()),
            'nazev' => htmlspecialchars($stranka->nadpis(Jazyk::CESTINA)),
            'id'    => (int)$stranka->id(),
        ]);
        $t->parse("preklady.{$blok}.tabulka.radek");
    }
    if ($stranky === []) {
        $t->parse("preklady.{$blok}.nic");
    } else {
        $t->parse("preklady.{$blok}.tabulka");
    }
    $t->assign('pocet', count($stranky));
    $t->parse("preklady.{$blok}");
};
$vypisStranky(StavPrekladu::ZASTARALY, 'strankyZastarale');
$vypisStranky(StavPrekladu::CHYBI, 'strankyChybi');

$vypisEmaily = static function (StavPrekladu $stav, string $blok) use ($prehledPrekladu, $t): void {
    $emaily = $prehledPrekladu->getEmaily($stav);
    foreach ($emaily as $definice) {
        $t->assign([
            'nazev' => htmlspecialchars($definice->nazev),
            'odkaz' => htmlspecialchars(EmailovaSablonaKontrola::odkazNaEditaci($definice->kod, Jazyk::ANGLICTINA)),
        ]);
        $t->parse("preklady.{$blok}.tabulka.radek");
    }
    if ($emaily === []) {
        $t->parse("preklady.{$blok}.nic");
    } else {
        $t->parse("preklady.{$blok}.tabulka");
    }
    $t->assign('pocet', count($emaily));
    $t->parse("preklady.{$blok}");
};
$vypisEmaily(StavPrekladu::ZASTARALY, 'emailyZastarale');
$vypisEmaily(StavPrekladu::CHYBI, 'emailyChybi');

$kratkeTexty = [
    'stitky'          => ['Štítky', 'aktivity/tagy', 'Anglický název se zadává u štítku.'],
    'kategorieStitku' => ['Kategorie štítků', null, 'Nemají editor, anglický název doplní vývojář migrací.'],
    'linie'           => ['Linie (název a krátký popis)', null, 'Nemají editor, anglické texty doplní vývojář migrací.'],
    'hlavickyLinii'   => ['Hlavičky linií („šéf RPG“)', 'web/hlavicky-linii', 'Pole „Sekce anglicky“ u hlavičky linie.'],
];
foreach ($prehledPrekladu->getChybejiciKratkeTexty() as $druh => $nazvy) {
    [$nazevDruhu, $odkaz, $kde] = $kratkeTexty[$druh];
    $t->assign([
        'druh'   => htmlspecialchars($nazevDruhu),
        'pocet'  => count($nazvy),
        'nazvy'  => htmlspecialchars(implode(', ', $nazvy)),
        'kde'    => htmlspecialchars($kde),
        'odkaz'  => (string)$odkaz,
    ]);
    if ($odkaz !== null) {
        $t->parse('preklady.kratke.radek.odkaz');
    }
    $t->parse('preklady.kratke.radek');
}
$t->parse('preklady.kratke');

$t->parse('preklady');
$t->out('preklady');
