<?php

/**
 * Úvodní stránka sloužící pro infopult a další účely. Zajišťuje registraci na
 * DrD, Trojboj, Gamecon, Placení aj.
 *
 * nazev: Infopult
 * ikona: bell-concierge
 * pravo: 100
 * submenu_hidden: true
 */

use Gamecon\Accounting;
use Gamecon\Accounting\TransactionCategoryEnum;
use Gamecon\Accounting\Transaction;
use Gamecon\Admin\FormularPracovnihoUzivatele;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Pravo;
use Gamecon\Shop\Shop;
use Gamecon\Stat;
use Gamecon\XTemplate\XTemplate;
use Gamecon\Shop\TypPredmetu;
use Gamecon\Role\Role;
use Gamecon\Uzivatel\Finance;
use Gamecon\Web\Info;
use Gamecon\SystemoveNastaveni\SystemoveNastaveniKlice;

/**
 * @var Uzivatel|null|void $u
 * @var Uzivatel|null|void $uPracovni
 * @var \Gamecon\Vyjimkovac\Vyjimkovac $vyjimkovac
 * @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni
 */

require_once __DIR__ . '/../_submoduly/ubytovani_tabulka.php';
require_once __DIR__ . '/../_submoduly/osobni-udaje/osobni_udaje.php';

$ok = '<img alt="OK" src="files/design/ok-s.avif" style="margin-bottom:-2px">';
$warn = '<img alt="warning" src="files/design/warning-s.avif" style="margin-bottom:-2px">';
$err = '<img alt="error" src="files/design/error-s.avif" style="margin-bottom:-2px">';

$nastaveni = ['ubytovaniBezZamku' => true, 'jidloBezZamku' => true];
$shop = $uPracovni ? new Shop($uPracovni, $u, $systemoveNastaveni, $nastaveni) : null;

const OPERATION_CANCEL_TRANSACTION = 'cancelTransaction';

include __DIR__ . '/_infopult_ovladac.php';

$x = new XTemplate(__DIR__ . '/infopult.xtpl');

$x->assign(['ok' => $ok, 'warn' => $warn, 'err' => $err, 'rok' => ROCNIK]);
if ($uPracovni) {
    $x->assign([
        'a' => $uPracovni->koncovkaDlePohlavi(),
        'ka' => $uPracovni->koncovkaDlePohlavi() ? 'ka' : '',
    ]);
}

$x->assign([
    'prihlasDisabled' => "disabled",
    'prijelADatMaterialyDisabled' => "disabled",
    'gcOdjedDisabled' => "disabled",
    'odhlasDisabled' => "disabled",
    'zrusitPrihlaseniDisabled' => '',
]);

// ubytovani vypis
$pokojVypis = Pokoj::zCisla(get('pokoj'));
$ubytovaniVypis = $pokojVypis ? $pokojVypis->ubytovani() : [];

if (get('pokoj')) {
    $x->assign('pokojVypis', htmlspecialchars((string) get('pokoj'), ENT_QUOTES));
    if ($pokojVypis) {
        $x->assign('ubytovaniVypis', array_uprint($ubytovaniVypis, function ($e) {
            $ne = $e->gcPritomen() ? '' : 'ne';
            $color = $ne ? '#f00' : '#0a0';
            $a = $e->koncA();
            return htmlspecialchars((string) $e->jmenoNick(), ENT_QUOTES) . " (<span style=\"color:$color\">{$ne}dorazil$a</span>)";
        }, '<br>'));
    } else
        throw new Chyba('pokoj ' . htmlspecialchars((string) get('pokoj'), ENT_QUOTES) . ' neexistuje nebo je prázdný');
}

if ($uPracovni) {
    if (!$uPracovni->gcPrihlasen()) {
        if ($systemoveNastaveni->prihlasovaniUcastnikuSpusteno()) {
            $x->assign('prihlasDisabled', '');
        } else {
            if (!$systemoveNastaveni->jsmeNaOstre()) {
                $x->assign('urlNastaveniZacatkuRegistraci', URL_ADMIN . '/nastaveni#' . SystemoveNastaveniKlice::REG_GC_OD);
                $x->assign('urlNastaveniKonceRegistraci', URL_ADMIN . '/nastaveni#' . SystemoveNastaveniKlice::REG_GC_DO);
                $x->assign('totoSeUkazujePouzeNaTestu', (new Info($systemoveNastaveni))->htmlTotoSeUkazujePouzeNaTestu());
                $x->parse('infopult.neprihlasen.registraceNaGcNeniSpustena.hintJakSpustitRegistrace');
            }
            $x->parse('infopult.neprihlasen.registraceNaGcNeniSpustena');
        }
        $x->parse('infopult.neprihlasen');
    }
    $pokoj = Pokoj::zUzivatele($uPracovni);
    $spolubydlici = $pokoj
        ? $pokoj->ubytovani()
        : [];
    $typyProPrehled = [
        TypPredmetu::PREDMET,
        TypPredmetu::TRICKO,
    ];
    if ($u->maPravo(Pravo::MUZE_RUSIT_NAKUPY)) {
        $typyProPrehled[] = TypPredmetu::VSTUPNE;
    }
    $stavUctuPracovnihoUzivatele = $uPracovni->finance()->stav();
    // seznam s odrážkou na každém řádku, bez řádků nic (ani prázdná odrážka)
    $odrazky = static fn (array $radky): string => $radky === []
        ? ''
        : '<ul>' . implode('', array_map(
            static fn (string $radek): string => '<li>' . htmlspecialchars($radek) . '</li>',
            $radky,
        )) . '</ul>';
    $x->assign([
        'stavUctu' => sprintf(
            '%s <span class="stav-uctu-castka" data-stav="%s">%s</span> Kč',
            $stavUctuPracovnihoUzivatele < 0
                ? $err
                : $ok,
            number_format($stavUctuPracovnihoUzivatele, 2, '.', ''),
            Finance::formatujCastku($stavUctuPracovnihoUzivatele),
        ),
        'stavStyle' => ($stavUctuPracovnihoUzivatele < 0 ? 'color: #f22; font-weight: bolder;' : ''),
        'pokoj' => $pokoj ? $pokoj->cislo() : '(nepřidělen)',
        // jméno, přezdívku i telefon si vyplnil sám ubytovaný
        'spolubydlici' => $odrazky(array_map(
            static fn (Uzivatel $spolubydla): string => "{$spolubydla->jmenoNick()} ({$spolubydla->id()}) {$spolubydla->telefon()}",
            $spolubydlici,
        )),
        'org' => $u->jmenoNick(),
        'orgA' => $u->koncovkaDlePohlavi(),
        'poznamka' => htmlspecialchars((string) $uPracovni->poznamka(), ENT_QUOTES),
        'ubytovani' => $odrazky($uPracovni->shop()->getRadkyPopisuUbytovani()),
        'nechceUbytovani' => $uPracovni->nechceUbytovani() ? 'ano' : 'ne',
        'balicek' => $uPracovni->balicekHtml(),
        // název položky je text: s uvozovkou nebo apostrofem by jinak rozbil HTML i potvrzovací dialog
        'prehledPredmetu' => implode("", array_map(fn(Transaction $t) => "<tr>" . "<td>" . htmlspecialchars($t->getDescription()) . "</td>" .
            ($u?->maPravo(Pravo::MUZE_RUSIT_NAKUPY) ?
                "<td><form method='post' onsubmit=\"" . htmlspecialchars('return confirm(' . json_encode('Opravdu zrušit objednávku ' . $t->getDescription(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . ');') . "\">" .
                "<input type='hidden' name='" . OPERATION_CANCEL_TRANSACTION . "' value='" . htmlspecialchars($t->getId()) . "'>" .
                "<button type='submit'><i class='fa fa-trash' aria-hidden='true'/></button>" .
                "</form></td>" :
            "<td></td>") .
            "</tr>", array_filter(Accounting::getPersonalFinance($uPracovni, showDiscounts: false)->getTransactions(),
        fn(Transaction $t) => $t->getCategory() == TransactionCategoryEnum::SHOP_ITEMS ||
                              $t->getCategory() == TransactionCategoryEnum::FOOD ||
                              ($u->maPravo(Pravo::MUZE_RUSIT_NAKUPY) && $t->getCategory() == TransactionCategoryEnum::VOLUNTARY_DONATION))))
    ]);

    $maObjednaneUbytovani = $uPracovni->shop()->ubytovani()->maObjednaneUbytovani();
    if (!$maObjednaneUbytovani) {
        $x->parse('infopult.uzivatel.nechceUbytovaniInfo');
    }
    $chybejiciUdaje = $uPracovni->chybejiciUdaje(
        Uzivatel::povinneUdajeProRegistraci($maObjednaneUbytovani),
    );
    $udajePovinneAleNezkontrolovane = $maObjednaneUbytovani && !$uPracovni->maZkontrolovaneUdaje();

    $udajeStav = '';
    if (count($chybejiciUdaje) > 0) {
        $udajeStav = $err . ' chybí údaje';
    } else {
        if ($maObjednaneUbytovani) {
            if ($udajePovinneAleNezkontrolovane) {
                $udajeStav = $err . ' zkontrolovat údaje';
            } else {
                $udajeStav = $ok . ' údaje v pořádku';
            }
        } else {
            $udajeStav = $ok . ' údaje kompletní';
        }
    }
    $x->assign('udajeStav', $udajeStav);

    if ($uPracovni->gcPrihlasen()) {
        if (!$uPracovni->gcPritomen()) {
            $x->assign('prijelADatMaterialyDisabled', '');
        } else if (!$uPracovni->gcOdjel()) {
            $x->assign('gcOdjedDisabled', '');
        }
    }
    // vrátit jde jen poslední krok, ostatní infopulťáci tlačítko nevidí
    if ($u->isOpravnenVracetStavNaGc()) {
        if ($uPracovni->gcOdjel()) {
            $x->parse('infopult.zrusitOdjezd');
        } else if ($uPracovni->gcPritomen()) {
            $x->parse('infopult.zrusitPrijezd');
        } else if ($uPracovni->gcPrihlasen()) {
            $prekazkyZruseniPrihlaseni = $uPracovni->getPrekazkyZruseniPrihlaseni();
            if ($prekazkyZruseniPrihlaseni !== []) {
                $x->assign([
                    'zrusitPrihlaseniDisabled' => 'disabled',
                    'prekazkyZruseniPrihlaseni' => implode(', ', $prekazkyZruseniPrihlaseni),
                ]);
                $x->parse('infopult.zrusitPrihlaseni.prekazky');
            }
            $x->parse('infopult.zrusitPrihlaseni');
        }
    }
    if ($uPracovni) {
        if (!$uPracovni->gcPrihlasen() || $uPracovni->gcPritomen()) {
            $x->parse('infopult.odhlasitZGc.prihlasenyNepritomny');
        } else if ($uPracovni->gcPrihlasen() && !$uPracovni->gcPritomen() && $u->maRoli(Role::CFO)) {
            $x->assign('odhlasDisabled', '');
        }
        $x->parse('infopult.odhlasitZGc');
    }

    $datumNarozeni = DateTimeImmutable::createFromMutable($uPracovni->datumNarozeni());
    $potrebujePotvrzeniKvuliVeku = potrebujePotvrzeni($datumNarozeni);
    $potvrzeniOd = $uPracovni->potvrzeniZakonnehoZastupceOd();
    $mameLetosniPotvrzeniKvuliVeku = $potvrzeniOd && $potvrzeniOd->format('Y') == ROCNIK;
    $nahranePotvrzeni = $uPracovni->potvrzeniZakonnehoZastupceSouborOd();
    $mameLetosniNahranePotvrzeni = $nahranePotvrzeni && $nahranePotvrzeni->format('Y') == ROCNIK;

    if ($potrebujePotvrzeniKvuliVeku) {
        if ($mameLetosniPotvrzeniKvuliVeku) {
            $x->assign("potvrzeniAttr", 'checked value=""');
            $x->assign("potvrzeniText", $ok . " má potvrzení od rodičů");
        } else {
            $x->assign("potvrzeniText", $err . " chybí potvrzení od rodičů!");
        }
        if ($mameLetosniNahranePotvrzeni) {
            $x->assign("potvrzeniOdkaz", '<a href="infopult/potvrzeni-rodicu?id=' . $uPracovni->id() . '">odkaz na potvrzení</a>');
        }
        $x->parse('infopult.uzivatel.potvrzeni');
    }

    // Formulář cizince: koleje vyžadují u ubytovaných cizinců (občanství ≠ CZE) registrační formulář.
    $jeUbytovanyCizinec        = $maObjednaneUbytovani && $uPracovni->jeCizinec();
    $formularCizinceOd         = $uPracovni->formularCizinceOd();
    $maLetosniFormularCizince  = $formularCizinceOd && $formularCizinceOd->format('Y') == ROCNIK;
    if ($jeUbytovanyCizinec) {
        if ($maLetosniFormularCizince) {
            $x->assign("formularCizinceAttr", 'checked value=""');
            $x->assign("formularCizinceText", $ok . " má formulář cizince");
        } else {
            $x->assign("formularCizinceText", $err . " chybí formulář cizince!");
        }
        $x->parse('infopult.uzivatel.formularCizince');
    }

    $x->assign("telefon", htmlspecialchars((string) $uPracovni->telefon(), ENT_QUOTES));

    if ($uPracovni->gcPrihlasen()) {
        $x->assign(
            'ubytovaniTabulka',
            UbytovaniTabulka::ubytovaniTabulkaZ(
                $shop->ubytovani(),
                $systemoveNastaveni,
                true,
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
                    $x->parse('infopult.uzivatel.jidlo.odkazStravenky.den.jidlo');
                }
                $x->parse('infopult.uzivatel.jidlo.odkazStravenky.den');
            }
            $x->parse('infopult.uzivatel.jidlo.odkazStravenky');
        }
        $x->parse('infopult.uzivatel.jidlo');
    }

    if ($systemoveNastaveni->jsmeNaLocale()) {
        $x->assign(
            'nfcCipUrl',
            URL_ADMIN
            . '/' . basename(__FILE__, '.php')
            . '/' . basename(__DIR__ . '/cip.php', '.php'),
        );
        $x->parse('infopult.uzivatel.cipLink');
    }

    if ($u->jeInfopultak() && !$u->jeSefInfopultu()) {
        $zpravyProPotvrzeni = [];
        $a = $uPracovni->koncovkaDlePohlavi();
        if (!$uPracovni->gcPritomen()) {
            $zpravyProPotvrzeni['materialy'] = "nemá potvrzeno že přijel{$a} a že dostal{$a} materiály";
        }
        if (Accounting::getPersonalFinance($uPracovni, showDiscounts: false)->getTotal() < 0) {
            $zpravyProPotvrzeni[] = 'má nedoplatek';
        }
        if ($potrebujePotvrzeniKvuliVeku && !$mameLetosniPotvrzeniKvuliVeku) {
            $zpravyProPotvrzeni[] = 'nemá potvrzení od rodičů';
        }
        if ($jeUbytovanyCizinec && !$maLetosniFormularCizince) {
            $zpravyProPotvrzeni[] = 'nemá formulář cizince';
        }
        if (count($chybejiciUdaje) > 0) {
            $zpravyProPotvrzeni[] = 'nemá kompletní osobní údaje';
        }
        if ($udajePovinneAleNezkontrolovane) {
            $zpravyProPotvrzeni[] = 'nemá zkontrolované osobní údaje';
        }
        if ($zpravyProPotvrzeni !== []) {
            $zpravyProPotvrzeni = array_map(static fn(string $zprava) => "- $zprava", $zpravyProPotvrzeni);
            $zpravyProPotvrzeniZruseniPraceText = implode("\n", $zpravyProPotvrzeni);

            $ucastnikNazev = $uPracovni->jeZena()
                ? 'Účastnice'
                : 'Účastník';
            $x->assign(
                'zpravaProPotvrzeniZruseniPrace',
                // json_encode kvůli JS error "SyntaxError: '' string literal contains an unescaped line break"
                json_encode(
                    "{$ucastnikNazev}\n{$zpravyProPotvrzeniZruseniPraceText}.\nPřesto ukončit práci s uživatelem?",
                ),
            );
            $x->parse('infopult.potvrditZruseniPrace');

            $zpravyProPotvrzeniZmenyStavu = $zpravyProPotvrzeni;
            unset($zpravyProPotvrzeniZmenyStavu['materialy']);
            if ($zpravyProPotvrzeniZmenyStavu !== []) {
                $zpravyProPotvrzeniZmenyStavuText = implode("\n", $zpravyProPotvrzeniZmenyStavu);
                $x->assign(
                    'zpravaProPotvrzeniZmenyStavu',
                    // json_encode kvůli JS error "SyntaxError: '' string literal contains an unescaped line break"
                    json_encode("{$ucastnikNazev}\n{$zpravyProPotvrzeniZmenyStavuText}.\nPřesto dát materiály?"),
                );
                $x->parse('infopult.potvrditZmenuStavu');
            }
        }
    }

    $maUbytovani = $uPracovni->shop()->ubytovani()->maObjednaneUbytovani();
    $x->assign(
        'udajeHtml',
        OsobniUdajeTabulka::osobniUdajeTabulkaZ($uPracovni, $maUbytovani),
    );

    $x->assign('qrKodPlatbaCeska', $uPracovni->finance()->dejQrKodProCeskouPlatbu()->getDataUri());
    $x->assign('qrKodPlatbaSlovenska', $uPracovni->finance()->dejQrKodProSlovenskouPlatbu()->getDataUri());
    $x->assign('qrKodPlatbaSepa', $uPracovni->finance()->dejQrKodProSepaPlatbu()->getDataUri());
    // Výchozí QR podle státu jako na webu: Slovák s českým QR platí koruny mimo SEPA a Fio si za příjem řekne o poplatek.
    $vychoziTypQrPlatby = $uPracovni->finance()->dejVychoziTypQrPlatby();
    $x->assign('vychoziTypQrPlatby', $vychoziTypQrPlatby);
    foreach (['cz' => 'qrCz', 'sk' => 'qrSk', 'sepa' => 'qrSepa'] as $typQrPlatby => $nazevPromenne) {
        $jeVychozi = $typQrPlatby === $vychoziTypQrPlatby;
        $x->assign([
            $nazevPromenne . 'TridaAktivni' => $jeVychozi ? ' is-aktivni' : '',
            $nazevPromenne . 'Stisknuto'    => $jeVychozi ? 'true' : 'false',
            $nazevPromenne . 'Skryto'       => $jeVychozi ? '' : ' hidden',
        ]);
    }
    if ($vychoziTypQrPlatby !== 'cz') {
        $x->assign(
            'nadpisVarovaniZahranici',
            $uPracovni->stat() === Stat::SK
                ? 'Účastník je ze Slovenska'
                : 'Účastník je ze zahraničí',
        );
        $x->parse('infopult.uzivatel.qrKodyPlateb.varovaniZahranici');
    }
    $x->assign('urlQrPrepinacPlateb', URL_WEBU . '/soubory/qr-prepinac-plateb.js');
    $x->parse('infopult.uzivatel.qrKodyPlateb');

    if (!$systemoveNastaveni->jsmeNaOstre()) {
        $x->assign(
            'htmlTotoSeUkazujePouzeNaTestu',
            (new Info($systemoveNastaveni))->htmlTotoSeUkazujePouzeNaTestu(),
        );
        $x->parse('infopult.uzivatel.idFioPohybu');
    }

    $x->parse('infopult.uzivatel.objednavky');
    $x->parse('infopult.uzivatel');
} else {
    $x->parse('infopult.neUzivatel');
}

// načtení předmětů a form s rychloprodejem předmětů, fixme
$rocnik = $systemoveNastaveni->rocnik();
$o = dbQuery(
    <<<SQL
  SELECT
    CONCAT(nazev,' ',model_rok) as nazev,
    kusu_vyrobeno-count(n.id_predmetu) as zbyva,
    p.id_predmetu,
    ROUND(p.cena_aktualni) as cena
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
    $zbyva = $r['zbyva'] === null ? '&infin;' : $r['zbyva'];
    $moznosti .= '<option value="' . $r['id_predmetu'] . '"' . ($r['zbyva'] > 0 || $r['zbyva'] === null ? '' : ' disabled') . '>' . $r['nazev'] . ' (' . $zbyva . ') ' . $r['cena'] . '&thinsp;Kč</option>';
}
$x->assign('predmety', $moznosti);

// rychloregistrace
if (!$uPracovni) { // nechceme zobrazovat rychloregistraci (zakladani uctu), kdyz mame vybraneho uzivatele pro praci
    $x->parse('infopult.rychloregistrace');
}

$x->parse('infopult');
// formuláře infopultu ukládají pracovnímu uživateli
echo FormularPracovnihoUzivatele::doplnDoFormularu($x->text('infopult'), $uPracovni);

require __DIR__ . '/../_shop.php';
