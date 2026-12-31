<?php

/**
 * Stránka k editaci ubytovacích informací
 *
 * nazev: Uživatel
 * ikona: user
 * pravo: 101
 */

use Gamecon\Accounting;
use Gamecon\Admin\FormularPracovnihoUzivatele;
use Gamecon\Dev\DeploymentsReader;
use Gamecon\Dev\OdkazDoArchivnihoAdmina;
use Gamecon\Dev\SsoParovaciCookie;
use Gamecon\Shop\Shop;
use Gamecon\Uzivatel\MedailonekKeSchvaleni;
use Gamecon\Uzivatel\SchvaleniMedailonku;
use Gamecon\Web\FotkaUzivatele;
use Gamecon\XTemplate\XTemplate;

require_once __DIR__ . '/_submoduly/osobni-udaje/osobni_udaje.php';

/**
 * @var Uzivatel|null|void $u
 * @var Uzivatel|null|void $uPracovni
 * @var Gamecon\Vyjimkovac\Vyjimkovac $vyjimkovac
 * @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni
 */

$odkazDoArchivu = static function (?string $ssoNonce) use ($u): OdkazDoArchivnihoAdmina {
    $reader = new DeploymentsReader();

    return new OdkazDoArchivnihoAdmina(
        $reader->unavailableReason() === null ? $reader->readArchives() : [],
        // Magické přihlášení patří přihlášenému adminovi, ne prohlíženému uživateli.
        $u?->id() ?? 0,
        defined('GAMECON_SSO_SECRET') ? GAMECON_SSO_SECRET : '',
        defined('ARCHIVE_GATE_SECRET') ? ARCHIVE_GATE_SECRET : '',
        $ssoNonce,
    );
};

// Token se podepíše až po kliknutí na ročník v historii účasti. Podepsaný při vykreslení by do kliknutí
// vypršel (platí 5 minut), nebo by jeho spárovací cookie mezitím přepsala jiná takhle podepsaná stránka.
if (isset($_GET['archiv'], $_GET['archiv_uzivatel'])) {
    $ssoNonce = bin2hex(random_bytes(16));
    $url = $odkazDoArchivu($ssoNonce)->proUzivatele((int) $_GET['archiv'], (int) $_GET['archiv_uzivatel']);
    if ($url !== null) {
        SsoParovaciCookie::nastav($ssoNonce);
        header('Location: ' . $url);
        exit;
    }
}

$ok   = '<img alt="OK" src="files/design/ok-s.avif" style="margin-bottom:-2px">';
$warn = '<img alt="warning" src="files/design/warning-s.avif" style="margin-bottom:-2px">';
$err  = '<img alt="error" src="files/design/error-s.avif" style="margin-bottom:-2px">';

$nastaveni = ['ubytovaniBezZamku' => true, 'jidloBezZamku' => true];
$shop      = $uPracovni
    ? new Shop($uPracovni, $u, $systemoveNastaveni, $nastaveni)
    : null;

include __DIR__ . '/_uzivatel_ovladac.php';

// Fotku vypravěče spravují Medailonky, tady je po ruce u toho, s kým se zrovna pracuje. Práva má stejná jako Medailonky.
// Odeslaný formulář se zpracuje, i když už fotka mezitím zmizela a s ní důvod formulář ukazovat (viz níže).
$fotka = $uPracovni && AdminMenu::isPodstrankaPristupna($u, 'aktivity', 'medailonky')
    ? new FotkaUzivatele($uPracovni)
    : null;
if ($fotka !== null) {
    $fotka->zpracujPost();
} elseif (FotkaUzivatele::isOdeslanyFormular()) {
    // organizátor mezitím přišel o práva Medailonků, nebo se v jiné záložce zrušil pracovní uživatel
    chyba($uPracovni
        ? 'Fotka se nezměnila, na fotku vypravěče už nemáš práva (Aktivity → Medailonky).'
        : 'Fotka se nezměnila, nepracuješ teď s žádným uživatelem.');
}

// Text medailonku, který pracovní uživatel poslal z Nastavení na webu, tu jde schválit (stejně jako ve Web →
// Schvalování medailonků); jen jeho, formulář mohl zůstat otevřený z doby, kdy se pracovalo s jiným.
$schvaleniMedailonku = new SchvaleniMedailonku($u);
if (SchvaleniMedailonku::isOdeslanyFormular()) {
    if (! $uPracovni) {
        chyba('Text medailonku se neschválil, nepracuješ teď s žádným uživatelem.');
    }
    $schvaleniMedailonku->zpracujPost(jenUzivatel: (int) $uPracovni->id());
}

$x = new XTemplate(__DIR__ . '/uzivatel.xtpl');

$x->assign(['ok' => $ok, 'err' => $err, 'rok' => ROCNIK]);
$x->assign('nechceUbytovani', '');
if ($uPracovni) {
    $x->assign([
        'a'  => $uPracovni->koncovkaDlePohlavi(),
        'ka' => $uPracovni->koncovkaDlePohlavi('ka'),
    ]);
}

// ubytovani vypis
$pokojVypis     = Pokoj::zCisla(get('pokoj'));
$ubytovaniVypis = $pokojVypis
    ? $pokojVypis->ubytovani()
    : [];

if (get('pokoj')) {
    $x->assign('pokojVypis', htmlspecialchars((string) get('pokoj'), ENT_QUOTES));
    if ($pokojVypis) {
        $x->assign('ubytovaniVypis', array_uprint($ubytovaniVypis, function (
            $e,
        ) {
            $ne    = $e->gcPritomen()
                ? ''
                : 'ne';
            $color = $ne
                ? '#f00'
                : '#0a0';
            $a     = $e->koncA();

            return htmlspecialchars((string) $e->jmenoNick(), ENT_QUOTES) . " (<span style=\"color:$color\">{$ne}dorazil$a</span>)";
        }, '<br>'));
    } else
        throw new Chyba('pokoj ' . htmlspecialchars((string) get('pokoj'), ENT_QUOTES) . ' neexistuje nebo je prázdný');
}

if ($uPracovni && $uPracovni->gcPrihlasen()) {
    $x->assign(
        'ubytovaniHtml',
        $shop->ubytovaniHtml(
            muzeEditovatUkoncenyProdej: true,
            muzeUbytovatPresKapacitu: $u->jeSefInfopultu(),
        ),
    );
    $x->assign('jidloHtml', $shop->jidloHtml(true));
    if ($shop->objednalNejakeJidlo()) {
        $x->assign('urlStravenky', URL_ADMIN . '/reporty/stravenky?format=html&id_uzivatele=' . $uPracovni->id());
        foreach ($shop->objednanaJidlaDleDnu() as $denData) {
            $x->assign('denStravenky', $denData['den']);
            foreach ($denData['jidla'] as $jidloData) {
                $x->assign([
                    'jidloStravenkyNazev' => $jidloData['nazev'],
                    'jidloStravenkyDruh'  => $jidloData['druh'],
                ]);
                $x->parse('uzivatel.jidlo.odkazStravenky.den.jidlo');
            }
            $x->parse('uzivatel.jidlo.odkazStravenky.den');
        }
        $x->parse('uzivatel.jidlo.odkazStravenky');
    }
    $x->parse('uzivatel.ubytovani');
    $x->parse('uzivatel.jidlo');
    $x->parse('uzivatel.pokojPridel');
}

if (!$uPracovni) {
    $x->parse('uzivatel.prodejAnonymni');
}

if (!$uPracovni) {
    $x->assign(
        'status',
        <<<HTML
        <div class="warning inline" onclick="document.getElementById('omniboxUzivateleProPraci').focus()">
            Vyberte uživatele
            <span class="skryt-pri-uzkem">(pole vlevo)</span>
            <span class="zobrazit-pri-uzkem">(pole nahoře)</span>
        </div>
        HTML,
    );
} elseif (!$uPracovni->gcPrihlasen()) {
    $x->assign('status', '<div class="error">Uživatel není přihlášen na GC</div>');
}

if ($uPracovni) {
    $up           = $uPracovni;
    $a            = $up->koncovkaDlePohlavi();
    $maObjednaneUbytovani = $up->shop()->ubytovani()->maObjednaneUbytovani();
    $pokoj        = Pokoj::zUzivatele($up);
    $spolubydlici = $pokoj
        ? $pokoj->ubytovani()
        : [];
    $x->assign([
        'prehled'       => Accounting::getPersonalFinance($up, showDiscounts: false)->formatForHtml(),
        'nechceUbytovani' => $up->nechceUbytovani() ? 'ano' : 'ne',
        'slevyAktivity' => ($akt = $up->finance()->slevyNaAktivity())
            ?
            '<li>' . implode('<li>', $akt)
            :
            '(žádné)',
        'slevyVse'      => ($vse = $up->finance()->slevyVse())
            ?
            '<li>' . implode('<li>', $vse)
            :
            '(žádné)',
    ]);
    if (!$maObjednaneUbytovani) {
        $x->parse('uzivatel.nechceUbytovaniInfo');
    }
    $datumNarozeni = DateTimeImmutable::createFromMutable($up->datumNarozeni());

    $x->parse('uzivatel.slevy');
    $x->parse('uzivatel.objednavky');
}

// form s osobními údaji
if ($uPracovni) {
    $x->assign(
        'udajeHtml',
        OsobniUdajeTabulka::osobniUdajeTabulkaZ($uPracovni, programOdkaz: true, kontrolaStavu: false),
    );
    $x->parse('uzivatel.udaje');
}

// historie účasti
if ($uPracovni) {
    $roky = $uPracovni->historiePrihlaseni();
    sort($roky);
    if ($roky) {
        // Bez nonce jen zjistí, kam se z kterého ročníku dá odkázat; podepisuje se až po kliknutí (viz výše).
        $odkazNaArchiv = $odkazDoArchivu(null);

        $odkazy = [];
        foreach ($roky as $rok) {
            $lzeOdkazat = (int)$rok !== $systemoveNastaveni->rocnik()
                && $odkazNaArchiv->proUzivatele((int)$rok, $uPracovni->id()) !== null;
            $odkazy[] = $lzeOdkazat
                ? '<a href="uzivatel?' . htmlspecialchars(http_build_query(['archiv' => (int)$rok, 'archiv_uzivatel' => $uPracovni->id()]))
                    . '" target="_blank" rel="noopener">' . $rok . '</a>'
                : (string)$rok;
        }
        $x->assign('historieUcastiHtml', implode(', ', $odkazy));
    } else {
        $x->assign('historieUcastiHtml', '(žádná)');
    }
    $x->parse('uzivatel.historieUcasti');
}

$medailonekKeSchvaleni = $uPracovni && $schvaleniMedailonku->smiSchvalovat()
    ? MedailonekKeSchvaleni::zUzivatele((int) $uPracovni->id())
    : null;
if ($medailonekKeSchvaleni?->isCekajici()) {
    $x->assign('schvaleniMedailonkuHtml', $schvaleniMedailonku->getHtml($medailonekKeSchvaleni, 'uzivatel'));
    $x->parse('uzivatel.schvaleniMedailonku');
}

if ($fotka !== null && $fotka->isRelevantniVRocniku($systemoveNastaveni->rocnik())) {
    $x->assign([
        'fotkaHtml'             => $fotka->getHtml(),
        'idPracovnihoUzivatele' => $uPracovni->id(),
    ]);
    $x->parse('uzivatel.fotka');
}

// načtení předmětů a form s rychloprodejem předmětů, fixme
$rocnik   = $systemoveNastaveni->rocnik();
$o        = dbQuery(
    <<<SQL
  SELECT
    CONCAT(nazev,' ',model_rok) AS nazev,
    kusu_vyrobeno-COUNT(n.id_predmetu) AS zbyva,
    p.id_predmetu,
    ROUND(p.cena_aktualni) AS cena
  FROM shop_predmety p
  LEFT JOIN shop_nakupy n ON(n.id_predmetu=p.id_predmetu AND n.rok = {$rocnik})
  WHERE p.stav > 0
    AND p.model_rok = {$rocnik}
  GROUP BY p.id_predmetu
  ORDER BY nazev
SQL,
);
$moznosti = '<option value="">(vyber)</option>';
while ($r = mysqli_fetch_assoc($o)) {
    $zbyva    = $r['zbyva'] === null
        ? '&infin;'
        : $r['zbyva'];

    $moznosti .= "<option value='{$r['id_predmetu']}'>{$r['nazev']} ($zbyva) {$r['cena']}&thinsp;Kč</option>";
}
$x->assign('predmety', $moznosti);

$x->parse('uzivatel');
// formuláře záložky ukládají pracovnímu uživateli
echo FormularPracovnihoUzivatele::doplnDoFormularu($x->text('uzivatel'), $uPracovni);
