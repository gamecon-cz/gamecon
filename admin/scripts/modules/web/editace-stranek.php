<?php

use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;
use Gamecon\Web\EditorTextuPozadavek;
use Gamecon\Web\KontextTextu;
use Gamecon\Web\NahravaniPoCastech;
use Gamecon\Web\NahravaniPoCastechPozadavek;
use Gamecon\Web\NahravaniPodEditorem;
use Gamecon\Web\OdkazNaWeb;
use Gamecon\Web\QrOdkaz;
use Gamecon\Web\StavPrekladuStranek;
use Gamecon\XTemplate\XTemplate;

/**
 * nazev: Editace stránek
 * ikona: pen-to-square
 * pravo: 105
 */

/**
 * @var Uzivatel $u
 */

$nahravaniPoCastech = NahravaniPoCastech::proUzivatele($u->id());
NahravaniPoCastechPozadavek::obslouzPokudJe($nahravaniPoCastech);
EditorTextuPozadavek::obslouzPokudJe(static function (): ?KontextTextu {
    $upravovanaStranka = get('id') ? Stranka::zId(get('id')) : null;

    return $upravovanaStranka ? KontextTextu::proStranku($upravovanaStranka) : null;
});

if (get('id') || get('akce') === 'nova') {
    // režim editace
    // ne $stranka: modul běží ve scope admin/index.php, který si v $stranka drží název stránky adminu pro submenu
    $upravovanaStranka = get('id') ? Stranka::zId(get('id')) : null;
    $nahravaniPodEditorem = $upravovanaStranka
        ? NahravaniPodEditorem::proStranku($upravovanaStranka, $nahravaniPoCastech)
        : null;
    $nahravaniPodEditorem?->zpracujPost();
    $stavPrekladuStranek = new StavPrekladuStranek();
    if ($upravovanaStranka && post('potvrditPreklad')) {
        $stavPrekladuStranek->potvrd($upravovanaStranka, $u->id());
        oznameni('Anglický obsah je označený jako aktuální');
    }
    $f = Stranka::form(get('id'));
    // bez přesměrování, ať se po uložení stihne zapsat stav překladu; odpověď formuláři pak posíláme sami
    $ulozeno = $f->processPost(redirect: false);
    if ($ulozeno !== false) {
        $idNoveStranky = $ulozeno === true ? null : (int)$ulozeno;
        $ulozenaStranka = Stranka::zId($idNoveStranky ?? get('id'));
        if ($ulozenaStranka) {
            $stavPrekladuStranek->poUlozeni(
                $upravovanaStranka?->isPrelozena() ? $upravovanaStranka->getObsah(Jazyk::ANGLICTINA) : null,
                $ulozenaStranka,
                $u->id(),
            );
        }
        if (is_ajax()) {
            die(json_encode(['id' => $idNoveStranky]));
        }
        back();
    }
    echo $upravovanaStranka
        ? OdkazNaWeb::html($upravovanaStranka->urlNaWebu(), 'Stránka na webu')
        : '';
    if ($upravovanaStranka && $stavPrekladuStranek->getStav($upravovanaStranka) === StavPrekladu::ZASTARALY) {
        $potvrzenoKdy = $stavPrekladuStranek->getPotvrzenoKdy($upravovanaStranka);
        $sablonaStavu = new XTemplate(__DIR__ . '/editace-stranek.xtpl');
        if ($potvrzenoKdy !== null) {
            $sablonaStavu->assign('potvrzenoKdy', $potvrzenoKdy->format('j. n. Y H:i'));
            $sablonaStavu->parse('zastaralyPreklad.potvrzenoKdy');
        } else {
            $sablonaStavu->parse('zastaralyPreklad.neovereno');
        }
        $sablonaStavu->parse('zastaralyPreklad');
        $sablonaStavu->out('zastaralyPreklad');
    }
    echo $f->full();
    if ($upravovanaStranka) {
        echo $nahravaniPodEditorem->html();
        echo (new QrOdkaz($upravovanaStranka->urlNaWebu(), 'qr-' . str_replace('/', '-', $upravovanaStranka->url())))->html();
    } else {
        echo '<p class="tip">Obrázky a soubory půjde nahrát, až stránku uložíš.</p>';
    }
    return;
}

$t = new XTemplate(__DIR__ . '/editace-stranek.xtpl');
$stavPrekladuStranek = new StavPrekladuStranek();
$jenStav = StavPrekladu::tryFrom((string)get('anglicky'));
$pocty = [];
// ne $stranka: v té si admin/index.php drží název stránky adminu pro submenu
foreach (Stranka::zVsech() as $jednaStranka) {
    // přesměrování má místo textu adresu a starou anglickou titulku web neukazuje, překládat není co
    $stav = StavPrekladuStranek::isKPrekladu($jednaStranka) ? $stavPrekladuStranek->getStav($jednaStranka) : null;
    if ($stav !== null) {
        $pocty[$stav->value] = ($pocty[$stav->value] ?? 0) + 1;
    }
    if ($jenStav !== null && $stav !== $jenStav) {
        continue;
    }
    $t->assign([
        'stranka'       => $jednaStranka,
        'anglicky'      => $stav?->getPopisek() ?? 'nepřekládá se',
        'anglickyTrida' => $stav?->value ?? 'presmerovani',
        'anglickyTitle' => htmlspecialchars($stav?->getNapoveda() ?? 'Přesměrování nebo stará anglická titulka, nepřekládá se.'),
    ]);
    $t->parse('editaceStranek.radek');
}
foreach (StavPrekladu::cases() as $stav) {
    $t->assign([
        'filtrStav'    => $stav->value,
        'filtrPopisek' => $stav->getPopisek(),
        'filtrPocet'   => $pocty[$stav->value] ?? 0,
        'filtrVybrany' => $stav === $jenStav ? ' vybrany' : '',
    ]);
    $t->parse('editaceStranek.filtr');
}
$t->assign('filtrVseVybrany', $jenStav === null ? ' vybrany' : '');
$t->parse('editaceStranek');
$t->out('editaceStranek');
