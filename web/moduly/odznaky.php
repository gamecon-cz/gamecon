<?php

declare(strict_types=1);

use Gamecon\Odznaky\KategorieOdznaku;
use Gamecon\Odznaky\Odznak;
use Gamecon\Odznaky\OdznakyUzivatele;
use Gamecon\Odznaky\StupenOdznaku;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Web\TvarPodlePoctu;

/**
 * Odznaky přihlášeného účastníka (/odznaky): souhrn jeho historie na GameConu, odznaky s postupem
 * a tipy, co zkusit příště. Viz docs/generated/odznaky.md
 *
 * @var Modul $this
 * @var \Gamecon\XTemplate\XTemplate $t
 * @var Uzivatel|null $u
 * @var SystemoveNastaveni $systemoveNastaveni
 */

$this->blackarrowStyl(true);
$this->info()->nazev('Odznaky');
// sdílení odznaku obrázkem, celé v prohlížeči (viz docs/generated/odznaky.md, Sdílení)
$this->pridejJsSoubor(__DIR__ . '/../soubory/blackarrow/odznaky/odznaky.js');

if (! $u) { // jen přihlášení
    throw new Neprihlasen();
}

$odznakyUzivatele = OdznakyUzivatele::proUzivatele($u, $systemoveNastaveni);
$souhrn = $odznakyUzivatele->getSouhrn();
$t->assign([
    'a'          => $u->koncovkaDlePohlavi(),
    // sdílí se titulka: /odznaky je jen pro přihlášené, příjemce by narazil na výzvu k přihlášení
    'urlSdileni' => htmlspecialchars(URL_WEBU),
]);

// kresby do štítu odznaku, čáry v poli 24 × 24
$ikonyKategorii = [
    // kalendář
    KategorieOdznaku::UCAST->value      => 'M7 3v3M17 3v3M4 10h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z',
    // kostka
    KategorieOdznaku::HRANI->value      => 'M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zM8.5 8.5h.01M15.5 8.5h.01M12 12h.01M8.5 15.5h.01M15.5 15.5h.01',
    // kompas
    KategorieOdznaku::OBJEVOVANI->value => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM15.5 8.5l-2 5-5 2 2-5z',
    // praporek
    KategorieOdznaku::LINIE->value      => 'M7 21V4M7 5h11l-2.5 3.5L18 12H7',
    // otevřená kniha
    KategorieOdznaku::VYPRAVENI->value  => 'M12 7c-2-1.5-5-2-8-1.5v12c3-.5 6 0 8 1.5 2-1.5 5-2 8-1.5v-12c-3-.5-6 0-8 1.5zM12 7v12',
];

$nazvyStupnu = [
    StupenOdznaku::BRONZOVY->value => 'bronz',
    StupenOdznaku::STRIBRNY->value => 'stříbro',
    StupenOdznaku::ZLATY->value    => 'zlato',
];

if ($souhrn->isPrazdny()) {
    $t->parse('odznaky.prazdny');
} else {
    $pocetRocniku = $souhrn->getPocetRocniku();
    $pocetAktivit = $souhrn->getPocetAktivit();
    $pocetHodin = $souhrn->getPocetHodin();
    $pocetLinii = $souhrn->getPocetLinii();
    $pocetVedenych = $souhrn->getPocetVedenychAktivit();
    $cisla = [
        [$pocetRocniku, TvarPodlePoctu::getTvar($pocetRocniku, 'ročník', 'ročníky', 'ročníků')],
        [$pocetAktivit, TvarPodlePoctu::getTvar($pocetAktivit, 'aktivita', 'aktivity', 'aktivit')],
        [$pocetHodin, TvarPodlePoctu::getTvar($pocetHodin, 'hodina ve hře', 'hodiny ve hře', 'hodin ve hře')],
        [$pocetLinii, TvarPodlePoctu::getTvar($pocetLinii, 'linie', 'linie', 'linií')],
    ];
    if ($pocetVedenych > 0) {
        $cisla[] = [
            $pocetVedenych,
            TvarPodlePoctu::getTvar($pocetVedenych, 'odvedená aktivita', 'odvedené aktivity', 'odvedených aktivit'),
        ];
    }
    // Sdílí se jen nenulová čísla: kdo aktivity jen vedl, nemá ročník ani odehranou aktivitu
    // a „0 ročníků, 0 aktivit…“ by se nechlubilo dobře. Když nezbude nic, tlačítko není.
    $cislaKeSdileni = array_values(array_filter($cisla, static fn (array $cislo) => $cislo[0] > 0));
    if ($cislaKeSdileni) {
        $castiSouhrnu = array_map(static fn (array $cislo) => $cislo[0] . ' ' . $cislo[1], $cislaKeSdileni);
        $posledniCastSouhrnu = array_pop($castiSouhrnu);
        $vycetSouhrnu = $castiSouhrnu
            ? implode(', ', $castiSouhrnu) . ' a ' . $posledniCastSouhrnu
            : $posledniCastSouhrnu;
        $t->assign([
            'textSdileniSouhrnu'  => htmlspecialchars("Můj GameCon v číslech: {$vycetSouhrnu}. A ty?"),
            'cislaSdileniSouhrnu' => htmlspecialchars(json_encode(
                $cislaKeSdileni,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            )),
        ]);
        $t->parse('odznaky.souhrn.sdilet');
    }
    foreach ($cisla as [$cislo, $popisek]) {
        $t->assign([
            'cislo'   => $cislo,
            'popisek' => $popisek,
        ]);
        $t->parse('odznaky.souhrn.cislo');
    }

    $rocniky = $souhrn->getRocniky();
    if ($rocniky) {
        $aktivityPodleRocniku = $souhrn->getPocetAktivitPodleRocniku();
        $t->assign('prvniRocnik', $souhrn->getPrvniRocnik());
        foreach ($rocniky as $rocnik) {
            $aktivitVRocniku = $aktivityPodleRocniku[$rocnik] ?? 0;
            $t->assign('rocnik', $rocnik);
            if ($aktivitVRocniku > 0) {
                $t->assign(
                    'aktivityRocniku',
                    $aktivitVRocniku . ' ' . TvarPodlePoctu::getTvar($aktivitVRocniku, 'aktivita', 'aktivity', 'aktivit'),
                );
                $t->parse('odznaky.souhrn.rocniky.rocnik.aktivity');
            }
            $t->parse('odznaky.souhrn.rocniky.rocnik');
        }
        $t->parse('odznaky.souhrn.rocniky');
    }

    $linie = $souhrn->getLinie();
    if ($linie) {
        // první je nejhranější, podle ní se měří délka pruhů
        $nejvicAktivit = max(1, $linie[0]->getPocetAktivit());
        foreach ($linie as $ucastVLinii) {
            $aktivitVLinii = $ucastVLinii->getPocetAktivit();
            $t->assign([
                'nazevLinie'    => htmlspecialchars(mb_ucfirst($ucastVLinii->getNazev())),
                'urlLinie'      => htmlspecialchars($ucastVLinii->getLinie()->url()),
                'aktivityLinie' => $aktivitVLinii . ' ' . TvarPodlePoctu::getTvar($aktivitVLinii, 'aktivita', 'aktivity', 'aktivit'),
                // i jediná aktivita má být na pruhu vidět
                'sirkaPruhu'    => max(2, (int) round(100 * $aktivitVLinii / $nejvicAktivit)),
            ]);
            // linie, která už neběží, nemá stránku, na kterou by šlo odkázat
            $t->parse($ucastVLinii->isLegacy()
                ? 'odznaky.souhrn.linie.linie.legacy'
                : 'odznaky.souhrn.linie.linie.bezici');
            $t->parse('odznaky.souhrn.linie.linie');
        }
        $t->parse('odznaky.souhrn.linie');
    }
    $t->parse('odznaky.souhrn');
}

$pocetZiskanych = count($odznakyUzivatele->getZiskaneOdznaky());
$pocetNabizenych = count(array_filter(
    $odznakyUzivatele->getOdznaky(),
    static fn (Odznak $odznak) => ! $odznak->isLegacy(),
));
$t->assign(
    'prehledOdznaku',
    $pocetZiskanych > 0
        ? 'Máš ' . $pocetZiskanych . ' ' . TvarPodlePoctu::getTvar($pocetZiskanych, 'odznak', 'odznaky', 'odznaků')
            . '. Každý má tři stupně (bronz, stříbro a zlato), pokud u něj není napsáno jinak.'
        : 'Zatím žádný nemáš, ' . $pocetNabizenych . ' jich na tebe čeká. Každý má tři stupně (bronz, stříbro a zlato), pokud u něj není napsáno jinak.',
);

// kdo ještě nic nemá, nedostane zeď šedých odznaků, rozbalí si ji sám
if ($souhrn->isPrazdny()) {
    $t->parse('odznaky.sbalenaZacatek');
    $t->parse('odznaky.sbalenaKonec');
}

foreach ($odznakyUzivatele->getOdznakyPodleKategorii() as $kodKategorie => $odznakyKategorie) {
    $t->assign([
        'kodKategorie'   => $kodKategorie,
        'nazevKategorie' => htmlspecialchars(KategorieOdznaku::from($kodKategorie)->getNazev()),
    ]);
    foreach ($odznakyKategorie as $odznak) {
        $stupen = $odznak->getStupen();
        $dalsiStupen = $odznak->getDalsiStupen();
        $prahy = $odznak->getPrahy();
        if ($odznak->isLegacy()) {
            // v legacy odznaku už postoupit nejde, vyšší stupně by jen slibovaly nedosažitelné
            $hodnotaOdznaku = $odznak->getHodnota();
            $prahy = array_filter($prahy, static fn (int $prah) => $hodnotaOdznaku >= $prah);
        }

        $stav = match (true) {
            $stupen === null       => 'Zatím nezískaný',
            $odznak->isBezStupnu() => 'Získaný',
            default                => mb_ucfirst($stupen->getNazev()) . ' stupeň',
        };
        if ($odznak->isBezStupnu()) {
            // úvod sbírky slibuje, že výjimka ze tří stupňů je u odznaku napsaná
            $stav .= ', bez stupňů';
        } elseif ($stupen !== null && $odznak->isNaMaximu()) {
            $stav .= ', nejvyšší';
        }

        $t->assign([
            'kod'         => htmlspecialchars($odznak->getKod()),
            'nazev'       => htmlspecialchars($odznak->getNazev()),
            'popis'       => htmlspecialchars($odznak->getPopis()),
            'ikona'       => $ikonyKategorii[$kodKategorie],
            'tridaStupne' => $stupen === null
                ? 'odznak-neziskany'
                : 'odznak-' . $stupen->value,
            'tridaMaxima' => $odznak->isNaMaximu() ? ' odznak-maximum' : '',
            'tridaLegacy' => $odznak->isLegacy() ? ' odznak-legacy' : '',
            'stav'        => $stav,
        ]);

        // tečky pod štítem: kolik stupňů odznak má a kolik z nich už je získaných (legacy má jen ty získané);
        // odznak se stupni má tytéž prahy ještě vypsané slovy
        $poradiStupne = 0;
        $stredTecek = 32;
        $rozestupTecek = 12;
        foreach ($prahy as $kodStupne => $prah) {
            $splneny = $odznak->getHodnota() >= $prah;
            $t->assign([
                'xTecky'     => $stredTecek + ($poradiStupne - (count($prahy) - 1) / 2) * $rozestupTecek,
                'tridaTecky' => $splneny ? 'odznak_tecka-ziskana' : 'odznak_tecka',
                'nazevPrahu' => $nazvyStupnu[$kodStupne],
                'prah'       => $prah,
            ]);
            $t->parse('odznaky.kategorie.odznak.tecka');
            if (! $odznak->isBezStupnu()) {
                $t->parse($splneny
                    ? 'odznaky.kategorie.odznak.prahy.prah.splneny'
                    : 'odznaky.kategorie.odznak.prahy.prah.nesplneny');
                $t->parse('odznaky.kategorie.odznak.prahy.prah');
            }
            ++$poradiStupne;
        }
        if ($prahy && ! $odznak->isBezStupnu()) {
            $t->parse('odznaky.kategorie.odznak.prahy');
        }

        if ($odznak->isLegacy()) {
            $t->parse('odznaky.kategorie.odznak.legacy');
            $t->parse('odznaky.kategorie.odznak.pamatka');
        }

        if ($odznak->getHodnota() > 0) {
            $t->assign('hodnota', htmlspecialchars('Máš ' . $odznak->getHodnotaSJednotkou() . '.'));
            $t->parse('odznaky.kategorie.odznak.hodnota');
        }

        $textKeSdileni = $odznak->getTextKeSdileni();
        if ($textKeSdileni !== null) {
            $stupenNaObrazku = $odznak->isBezStupnu()
                ? 'Získaný odznak'
                : mb_ucfirst($stupen->getNazev()) . ' stupeň';
            $t->assign([
                'textSdileni'    => htmlspecialchars($textKeSdileni),
                // řádky do obrázku: stupeň slovy a za co odznak je (jednotka je ve 4. pádu)
                'stupenSdileni'  => htmlspecialchars($stupenNaObrazku . ($odznak->isLegacy() ? ' · vzpomínka' : '')),
                'hodnotaSdileni' => htmlspecialchars('za ' . $odznak->getHodnotaSJednotkou()),
            ]);
            $t->parse('odznaky.kategorie.odznak.sdilet');
        }

        if ($dalsiStupen !== null) {
            $t->assign([
                'procentPostupu' => (int) round(100 * $odznak->getPostup()),
                'hodnotaCislem'  => $odznak->getHodnota(),
                'dalsiPrah'      => $odznak->getDalsiPrah(),
                'zbyva'          => htmlspecialchars(
                    $odznak->isBezStupnu()
                        ? "Ještě {$odznak->getZbyvaSJednotkou()} do odznaku."
                        : "Ještě {$odznak->getZbyvaSJednotkou()} do {$dalsiStupen->getNazevVeDruhemPadu()} stupně.",
                ),
            ]);
            $t->parse('odznaky.kategorie.odznak.postup');
        } elseif (! $odznak->isLegacy() && ! $odznak->isBezStupnu()) {
            $t->parse('odznaky.kategorie.odznak.maximum');
        }

        $t->parse('odznaky.kategorie.odznak');
    }
    $t->parse('odznaky.kategorie');
}

$tipy = $odznakyUzivatele->getTipy();
foreach ($tipy as $tip) {
    $t->assign('textTipu', htmlspecialchars($tip->getText()));
    if ($tip->getUrl() !== null && $tip->getLinie() !== null) {
        $t->assign([
            'urlTipu'        => htmlspecialchars($tip->getUrl()),
            'nazevLinieTipu' => htmlspecialchars((string) $tip->getLinie()->nazev()),
        ]);
        $t->parse('odznaky.tipy.seznam.tip.odkaz');
    }
    $t->parse('odznaky.tipy.seznam.tip');
}
// bez tipů žádný prázdný seznam, jen věta a tlačítka
$t->parse($tipy
    ? 'odznaky.tipy.seznam'
    : 'odznaky.tipy.bezTipu');
$t->assign('gcPrihlaska', $u->gcPrihlasen() ? 'Upravit přihlášku' : 'Přihláška na GameCon');
$t->parse('odznaky.tipy');
