<?php

declare(strict_types=1);

use Gamecon\Admin\ApiAdminu;
use Gamecon\Admin\OmniboxAdminu;
use Gamecon\Admin\PracovniUzivatel;
use Gamecon\Admin\PristupDoAdminu;
use Gamecon\Admin\VzhledAdminu;
use Gamecon\Admin\VzhledAdminuHtml;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Pravo;
use Gamecon\Role\Role;
use Gamecon\SystemoveNastaveni\SystemoveNastaveniHtml;
use Gamecon\Uzivatel\Platby;
use Gamecon\Uzivatel\PrepnutiNaUzivatele;
use Gamecon\Web\Info;
use Gamecon\Web\Urls;
use Gamecon\Web\VerzeSouboru;
use Gamecon\XTemplate\XTemplate;

require __DIR__ . '/../nastaveni/zavadec.php';

/** získáme @var array|string[] $protipy */
require_once __DIR__ . '/scripts/admin-menu.php'; // třída administračního menu

if (HTTPS_ONLY) {
    httpsOnly();
}

// Během kopírování databáze chybí tabulky uživatelů, takže přihlášení z DB by selhalo.
// Stav se proto vydá dřív a oprávnění se pozná podle značky, kterou do session dala stránka Nastavení.
if (get('ajax') === SystemoveNastaveniHtml::AJAX_STAV_KOPIE_KLIC) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION[Uzivatel::UZIVATEL]['id_uzivatele'])
        || empty($_SESSION[SystemoveNastaveniHtml::SMI_VIDET_STAV_KOPIE_SESSION_KLIC])
    ) {
        http_response_code(403);
        exit;
    }
    SystemoveNastaveniHtml::ajaxStavKopieDatabazeZOstre();
    exit;
}

// nastaví uživatele $u a $uPracovni
require __DIR__ . '/scripts/prihlaseni.php';
/*
 * @var Uzivatel|void|null $u
 * @var Uzivatel|void|null $uPracovni
 */

[$stranka, $podstranka] = parseRoute();

include __DIR__ . '/_symfony.php';

// smí v adminu stránku, která API a zvláštní stránky potřebuje; jinak ho odmítnou
// (třeba Schvalování medailonků je nepotřebuje, viz PristupDoAdminu::PRAVA_JEN_STRANKY)
$maPristupDoAdminu = PristupDoAdminu::isPovolen($u);

// nastavení stránky, prázdná url => přesměrování na úvod
if (! $stranka) {
    if ($u) {
        if ($u->jeOrganizator() && $u->maPravo(Pravo::ADMINISTRACE_INFOPULT)) {
            back(URL_ADMIN . '/' . basename(__DIR__ . '/scripts/modules/uzivatel.php', '.php'));
        }
        if ($u->maPravo(Pravo::ADMINISTRACE_INFOPULT)) {
            back(URL_ADMIN . '/' . basename(__DIR__ . '/scripts/modules/infopult/infopult.php', '.php'));
        }
        if ($u->maPravo(Pravo::ADMINISTRACE_MOJE_AKTIVITY)) {
            back(URL_ADMIN . '/' . basename(__DIR__ . '/scripts/modules/moje-aktivity'));
        }
        // jinak první stránka menu, kterou smí (menu je podle práva, pak názvu), třeba jen Prezence
        if (PristupDoAdminu::isPovolenaStranka($u)) {
            foreach ((new AdminMenu(__DIR__ . '/scripts/modules/'))->pole() as $url => $polozka) {
                if (AdminMenu::isPristupna($u, $polozka)) {
                    back(URL_ADMIN . '/' . $url);
                }
            }
        }
        back(URL_WEBU);
    }
}

if ($stranka === 'api') {
    $kodOdmitnuti = ApiAdminu::getKodOdmitnuti($podstranka, $u !== null, $maPristupDoAdminu);
    if ($kodOdmitnuti !== null) {
        ApiAdminu::odmitni($kodOdmitnuti);

        return;
    }
    $apiDir = __DIR__ . '/scripts/api';
    chdir($apiDir);
    if (is_file($apiDir . '/' . $podstranka . '.php')) {
        require $podstranka . '.php';
    } else {
        http_response_code(404);
        echo 'API endpoint not found.';
    }

    return;
}

global $systemoveNastaveni;
$info = new Info($systemoveNastaveni);
$info->nazev('Administrace');

// vzhled administrace (klasický / moderní), volba z výběru při první návštěvě nebo z přepínače v patičce
$vzhledAdminu = null;
$vzhledAdminuHtml = null; // používá i online prezence v Moje aktivity, která nemá rám adminu
$vzhled = VzhledAdminu::VYCHOZI;
if ($u) {
    $vzhledAdminu = new VzhledAdminu($_SESSION);
    $vzhledAdminuHtml = new VzhledAdminuHtml($vzhledAdminu);
    if (post(VzhledAdminu::POST_KLIC) !== null) {
        $zvolenyVzhled = $vzhledAdminu->zpracujVolbu($u->id(), (string) post(VzhledAdminu::POST_KLIC));
        if ($zvolenyVzhled !== null) {
            oznameni("Administrace má teď {$zvolenyVzhled->getNazev()} vzhled. Přepnout ho můžeš kdykoli dole na stránce.");
        }
        back();
    }
    $vzhled = $vzhledAdminu->getVzhled($u->id());
}

// Odkaz na kotvu musí nést adresu stránky, samotné #kotva by se vůči <base> otevřelo na úvodní stránce adminu.
$urlStranky = htmlspecialchars(Urls::getCestaNaTomtoWebu($_SERVER['REQUEST_URI'] ?? ''));

// xtemplate inicializace
$xtpl = new XTemplate(__DIR__ . '/' . $vzhled->getSablona());
$xtpl->assign([
    'headerPageInfo'          => $info->html(),
    'base'                    => URL_ADMIN . '/',
    'urlStranky'              => $urlStranky,
    'cssVersions'             => new VerzeSouboru(__DIR__ . '/files/design', 'css'),
    'jsVersions'              => new VerzeSouboru(__DIR__ . '/files', 'js'),
    'urlSPracovnimUzivatelem' => $uPracovni
        ? getCurrentUrlWithQuery([
            'pracovni_uzivatel' => $uPracovni->id(),
        ])
        : '',
]);

// kontrola přihlášení při ajaxovém volání (kvůli elektronickým prezenčkám)
if (! $u && get('ajax')) {
    http_response_code(403);
}

// zobrazení stránky
if (! $u && ! PristupDoAdminu::isVerejnaStranka($stranka)) {
    require __DIR__ . '/login.php';
    profilInfo();

    return;
}

// Zvláštní stránky (bez rámu adminu: program účastníka, reporty, omnibox) jen pro toho, kdo v adminu něco smí, stejně
// jako API. Omnibox, který vydá kontakty a zůstatky kohokoli, jen tomu, komu ho admin nabízí (OmniboxAdminu); reporty,
// online prezence a potvrzení rodičů hlídají svá práva samy. Odmítnutému se ukáže stránka 403.
$zvlastniSkript = null;
if (is_file(__DIR__ . '/scripts/zvlastni/' . $stranka . '.php')) {
    $zvlastniSkript = [__DIR__ . '/scripts/zvlastni/', $stranka . '.php'];
} elseif (is_file(__DIR__ . '/scripts/zvlastni/' . $stranka . '/' . $podstranka . '.php')) {
    $zvlastniSkript = [__DIR__ . '/scripts/zvlastni/' . $stranka, $podstranka . '.php'];
}
$smiZvlastniStranku = match (true) {
    PristupDoAdminu::isVerejnaStranka($stranka) => true,
    $stranka === OmniboxAdminu::STRANKA         => OmniboxAdminu::isPovolen($u),
    default                                     => $maPristupDoAdminu,
};
if ($zvlastniSkript !== null && $smiZvlastniStranku) {
    [$adresarZvlastnihoSkriptu, $zvlastniSkriptSoubor] = $zvlastniSkript;
    chdir($adresarZvlastnihoSkriptu);

    return require $zvlastniSkriptSoubor;
}

if ($systemoveNastaveni->jeApril()) {
    $xtpl->parse('all.april');
}

if (VAROVAT_O_ZASEKLE_SYNCHRONIZACI_PLATEB && $u && $u->jeOrganizator() && empty($_SESSION['VAROVAN_O_ZASEKLE_SYNCHRONIZACI_PLATEB'])) {
    $platbyNaposledyAktualizovanyKdy = (new Platby($systemoveNastaveni))->platbyNaposledyAktualizovanyKdy();
    if (
        $platbyNaposledyAktualizovanyKdy === null
        || $platbyNaposledyAktualizovanyKdy < new DateTimeImmutable('-1 day')
    ) {
        varovani(
            'Platby z Fio byly naposledy aktualizovány ' . (
                $platbyNaposledyAktualizovanyKdy === null
                    ? '"nikdy"'
                    : DateTimeCz::createFromInterface($platbyNaposledyAktualizovanyKdy)->relativni()
            ),
            false,
        );
        $_SESSION['VAROVAN_O_ZASEKLE_SYNCHRONIZACI_PLATEB'] = time();
    }
}

// načtení menu
$menuObject = new AdminMenu(__DIR__ . '/scripts/modules/');
$menu = $menuObject->pole();

// načtení submenu
$submenu = [];
$submenuObject = null;
if (! empty($menu[$stranka]['submenu'])) {
    $submenuObject = new AdminMenu(__DIR__ . '/scripts/modules/' . $stranka . '/', true);
    $submenu = $submenuObject->pole();
}

// zjištění práv na zobrazení stránky; zvláštní stránka, kam sem došel, mu přístupná není
$strankaExistuje = isset($menu[$stranka]) || $zvlastniSkript !== null;
$podstrankaExistuje = isset($submenu[$podstranka]);
$uzivatelMaPristup = AdminMenu::isPristupna($u, $menu[$stranka] ?? null, $submenu[$podstranka] ?? null);

$submenuDoplnek = '';
// nadpis horní lišty moderního vzhledu, i pro online prezenci v Moje aktivity, která má lištu vlastní
$nazevSekce = $menu[$stranka]['nazev'] ?? 'Administrace';

// konstrukce stránky
if ($strankaExistuje && $uzivatelMaPristup) {
    $_SESSION['id_admin'] = $u->id(); // součást interface starých modulů
    $_SESSION['id_uzivatele'] = $uPracovni
        ? $uPracovni->id()
        : null; // součást interface starých modulů
    $BEZ_DEKORACE = false;
    if ($submenu) {
        $soubor = $podstranka && $podstrankaExistuje
            ? $submenu[$podstranka]['soubor']
            : $submenu[$stranka]['soubor'];
    } else {
        $soubor = $menu[$stranka]['soubor'];
        $info->nazev($menu[$stranka]['nazev']);
    }
    ob_start(); // výstup uložíme do bufferu
    require $soubor;

    if ($submenuObject && $submenuObject->patickaSoubor()) {
        require $submenuObject->patickaSoubor();
    }

    $vystup = ob_get_clean();
    // jak se vzhledy ujaly (reporty Vzhled administrace); i stránky bez rámu, třeba Moje aktivity
    if ($vzhledAdminu !== null && VzhledAdminu::isZobrazeniStranky($_SERVER)) {
        $vzhledAdminu->zaznamenejZobrazeniStranky($u->id(), $systemoveNastaveni->ted());
    }
    if ($BEZ_DEKORACE) {
        echo $vystup;
    } else {
        $xtpl->assign('obsahRetezec', $vystup);
    }
    unset($_SESSION['id_uzivatele'], $_SESSION['id_admin']);
    if ($BEZ_DEKORACE) {
        return;
    }
} elseif ($strankaExistuje && ! $uzivatelMaPristup) {
    http_response_code(403);
    if ($u) {
        $xtpl->assign('a', $u->koncovkaDlePohlavi());
        $xtpl->assign('login', $u->login());
        $xtpl->parse('all.zakazano.kdoJsi');
    }
    $xtpl->parse('all.zakazano');
} else {
    $stareRouty = include __DIR__ . '/stare-routy.php';
    if ($novaRouta = $stareRouty[$stranka] ?? false) {
        back(URL_ADMIN . '/' . $novaRouta);
    }
    http_response_code(404);
    $xtpl->parse('all.nenalezeno');
}

// operátor - info & odhlašování
$xtpl->assign('a', $u->koncovkaDlePohlavi());
$xtpl->assign('operator', $u->jmenoNick());
$odkazZpetZPrepnuti = $prepnutiNaUzivatele->getOdkazZpet();
if ($odkazZpetZPrepnuti !== null) {
    $xtpl->assign([
        'urlZpetZPrepnuti'  => htmlspecialchars($odkazZpetZPrepnuti['url']),
        'textZpetZPrepnuti' => htmlspecialchars($odkazZpetZPrepnuti['nazev']),
    ]);
    $xtpl->parse('all.operator.zpetZPrepnuti');
}
if ($u && PrepnutiNaUzivatele::smiPrepinat($u)) {
    $dataOmnibox = [];
    if ($u->jeInfopultak() && ! $u->muzePrepnoutNaJinehoUzivatele()) {
        $dataOmnibox['jenSRolemi'] = [Role::LETOSNI_VYPRAVEC, Role::LETOSNI_PARTNER];
    }
    $xtpl->assign('dataOmniboxJson', htmlspecialchars(json_encode($dataOmnibox, JSON_FORCE_OBJECT)));
    $xtpl->parse('all.operator.prepnutiUzivatele');
}
$xtpl->parse('all.operator');
// výběr uživatele, stejnému okruhu, jakému ho zpracuje admin/scripts/prihlaseni.php
if (PracovniUzivatel::isPovolen($u)) {
    if ($uPracovni) {
        $xtpl->assign('uPracovni', $uPracovni);
        $xtpl->parse('all.uzivatel.vybrany');
    } else {
        $xtpl->parse('all.uzivatel.omnibox');
    }
    $historiePredchozich = $_SESSION['pracovni_uzivatel_predchozi'] ?? [];
    if (! is_array($historiePredchozich)) {
        $historiePredchozich = $historiePredchozich ? [$historiePredchozich] : [];
    }
    $idPracovnihoUzivatele = $uPracovni ? $uPracovni->id() : null;
    $idPredchoziho = null;
    foreach ($historiePredchozich as $idZHistorie) {
        if ($idZHistorie !== $idPracovnihoUzivatele) {
            $idPredchoziho = $idZHistorie;
            break;
        }
    }
    if ($idPredchoziho) {
        $predchozi = Uzivatel::zId($idPredchoziho);
        if ($predchozi) {
            $xtpl->assign('adminUrl', URL_ADMIN);
            $xtpl->assign('predchoziId', $predchozi->id());
            $xtpl->assign('predchoziJmenoNick', $predchozi->jmenoNick());
            $xtpl->parse('all.uzivatel.predchozi');
        }
    }
    $xtpl->parse('all.uzivatel');
}

// výstup menu
foreach ($menu as $url => $polozka) {
    if (AdminMenu::isPristupna($u, $polozka)) {
        $xtpl->assign('url', $url);
        $xtpl->assign('nazev', $polozka['nazev']);
        $xtpl->assign('ikona', $polozka['ikona'] ?? 'circle');
        $xtpl->assign('aktivni', $stranka === $url
            ? 'class="active"'
            : '');
        $xtpl->assign('ariaAktivni', $stranka === $url
            ? 'aria-current="page"'
            : '');
        $xtpl->parse('all.menuPolozka');
    }
}

// submenu setřídění dle group, pak order, pak nazev
uasort($submenu, function (
    $a,
    $b,
) {
    $diff = $a['group'] - $b['group'];
    if ($diff === 0) {
        $diff = $a['order'] - $b['order'];
        if ($diff === 0) {
            return 0;
        }
    }

    return $diff;
});

// Pojmenované skupiny (hlavička submenu_skupina) jsou sloupce s nadpisem nad první položkou, kterou uživatel vidí.
// Bez nich zůstává staré pravidlo: nový sloupec začíná položkou s pořadím 1 ve skupině vyšší než 1.
$nazvySkupin = [];
foreach ($submenu as $polozka) {
    if ($polozka['skupina'] !== null) {
        $nazvySkupin[$polozka['group']] ??= $polozka['skupina'];
    }
}
$predchoziSkupina = null;

// výstup submenu
$allHidden = true;
foreach ($submenu as $url => $polozka) {
    if (AdminMenu::isPristupna($u, $polozka)) {
        $xtpl->assign('url', $url === $stranka
            ? $url
            : $stranka . '/' . $url);
        $xtpl->assign('nazev', $polozka['nazev']);
        if ($polozka['ikona']) {
            $xtpl->assign('ikona', $polozka['ikona']);
            $xtpl->parse('all.submenu.polozka.ikona');
        }
        $addAttributes = [];
        if ($polozka['link_in_blank']) {
            $addAttributes[] = 'target="_blank"';
        }
        if (($podstranka !== '' && $podstranka === $url) || ($podstranka === '' && $stranka === $url)) {
            $addAttributes[] = 'class="activeSubmenuLink"';
            $info->nazev($polozka['nazev']);
        }
        $xtpl->assign('add_attributes', implode(' ', $addAttributes));

        $displayPolozka = '';
        if (! empty($polozka['hidden'])) {
            $displayPolozka = 'none';
        } else {
            $allHidden = false;
        }
        $xtpl->assign('displayPolozka', $displayPolozka);

        $itemBreak = '';
        $nadpisSkupiny = '';
        if ($nazvySkupin !== []) {
            if ($predchoziSkupina !== $polozka['group']) {
                if ($predchoziSkupina !== null) {
                    $itemBreak = '</ul></li><li><ul class="adm_submenu_group">';
                }
                $nadpisSkupiny = isset($nazvySkupin[$polozka['group']])
                    ? 'data-skupina="' . htmlspecialchars($nazvySkupin[$polozka['group']], ENT_QUOTES) . '"'
                    : '';
            }
            $predchoziSkupina = $polozka['group'];
        } elseif ($polozka['order'] === 1 && $polozka['group'] > 1) {
            $itemBreak = '</ul></li><li><ul class="adm_submenu_group">';
        }
        $xtpl->assign('break', $itemBreak);
        $xtpl->assign('nadpisSkupiny', $nadpisSkupiny);
        $xtpl->assign('tridaPolozky', $polozka['zvyraznena']
            ? ' adm_submenu_item_zvyraznena'
            : '');

        $xtpl->assign('group', $polozka['group']);
        $xtpl->assign('order', $polozka['order']);
        $xtpl->parse('all.submenu.polozka');
    }
}
$xtpl->assign('stranka', $stranka);
$xtpl->assign('podstranka', $podstranka);
$xtpl->assign('submenuTridy', $nazvySkupin !== []
    ? ' submenu-se-skupinami'
    : '');
// doplnek stojí ve vlastním sloupci vedle podmenu (na telefonu pod ním), obal ho s podmenu skládá dohromady;
// je mimo #submenu, takže se skrývá zvlášť, ať bez viditelného podmenu nezůstane samotný
$zobrazitDoplnek = ! $allHidden && $submenuDoplnek !== '';
$xtpl->assign('submenuObalTrida', $zobrazitDoplnek
    ? ' submenu-obal-s-doplnkem'
    : '');
if ($zobrazitDoplnek) {
    $xtpl->assign('doplnek', $submenuDoplnek);
    $xtpl->parse('all.submenu.doplnek');
}
$xtpl->assign('displaySubmenu', $allHidden ? 'none' : '');
$xtpl->parse('all.submenu');

$protipy = [
    'tlačítka, které mají podtržené písmeno, je možné zrychleně použít pomocí alt+písmeno',
    'užij si GameCon',
    'alt+u vybírá uživatele, alt+z ruší',
    'odhlášením uživatele z GC se nenávratně zruší všechny jeho aktivity a nákupy',
    'osobní údaje lze upravit kliknutím a přepsáním na úvodní straně',
    'používání klávesových zkratek urychlí práci',
    '<q>Bacha, tady můžeš něco posrat, seš si jistej, že víš co děláš?"</q> -Cemi, 2022',
];

$info->nazev($info->nazev() ?? '', 'Administrace');
// výstup
$xtpl->assign('protip', $protipy[array_rand($protipy)]);
$xtpl->parse('all.paticka');
// výběr a přepínač vzhledu jen pro toho, kdo v adminu něco smí (třeba jen Schvalování medailonků), ne pro účastníka na stránce 403
$maStrankuVAdminu = $maPristupDoAdminu || PristupDoAdminu::isPovolenaStranka($u);
$xtpl->assign([
    'nazevSekce'      => $nazevSekce,
    'prepinacVzhledu' => $maStrankuVAdminu ? $vzhledAdminuHtml?->getPrepinacHtml($u->id()) ?? '' : '',
    'vyberVzhledu'    => $maStrankuVAdminu ? $vzhledAdminuHtml?->getVyberHtml($u->id()) ?? '' : '',
]);
$xtpl->assign('chyba', chyba::vyzvedniHtml());
$xtpl->assign('jsVyjimkovac', Gamecon\Vyjimkovac\Vyjimkovac::js(URL_WEBU));
$xtpl->assign('headerPageInfo', $info->html());
$xtpl->parse('all');
$xtpl->out('all');
profilInfo();

$ribbonLabel = $systemoveNastaveni->prostredi()->ribbonLabel();
if ($ribbonLabel !== '') {
    $xtpl->assign('ribbonLabel', $ribbonLabel);
    $xtpl->parse('all.ribbon');
}
