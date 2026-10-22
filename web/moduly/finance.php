<?php

use Gamecon\Accounting;
use Gamecon\Jazyk\Jazyk;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Uzivatel\Finance;

$this->blackarrowStyl(true);

/** @var Uzivatel|null $u */
/** @var SystemoveNastaveni $systemoveNastaveni */

if (!$u) { //jen přihlášení
    throw new \Neprihlasen();
}
if (!FINANCE_VIDITELNE) {
    $urlWebu = URL_WEBU;
    echo <<<HTML
<div class="stranka">
    <h1>Přehled financí</h1>

    <p>Zde by byl seznam všech položek, které sis letos na GameConu objednal(a) a tvůj celkový stav financí.</p>

    <p><a href="{$urlWebu}">Zpět na <i>Úvodní stránku</i></a></p>
</div>
HTML;

    return; // přehled vidí jen přihlášení na GC (a jen po začátku letošních registrací)
}

$veci      = Accounting::getPersonalFinance($u, showDiscounts: true);
$slevyA    = array_flat('<li>', $u->finance()->slevyNaAktivity(), '</li>');
$slevyV    = array_flat('<li>', $u->finance()->slevyVse(), '</li>');
$bonusZaVedeniAktivit = Finance::zaokouhli($u->finance()->bonusZaAktivity());
if ($bonusZaVedeniAktivit > 0.0) {
    $slevyA .= '<li>bonus za vedení aktivit ' . Finance::formatujCastku($bonusZaVedeniAktivit) . '&thinsp;Kč</li>';
}
$zaplaceno = $u->finance()->stav() >= 0;
$limit     = false;

$a   = $u->koncovkaDlePohlavi();
$uid = $u->id();
$vychoziTypQrPlatby = $u->finance()->dejVychoziTypQrPlatby();

if (!$zaplaceno) {
    $nejblizsiHromadneOdhlasovaniKdy = $systemoveNastaveni->nejblizsiHromadneOdhlasovaniKdy();
    $nejpozdejiZaplatitDo            = $systemoveNastaveni->nejpozdejiZaplatitDo(
        $systemoveNastaveni->ted(),
    );
    // věty o platbě jsou zatím jen česky, datum v nich musí být taky
    $limit                           = datum4($nejpozdejiZaplatitDo, Jazyk::CESTINA);
    $castkaCZ = Finance::formatujCastku(-$u->finance()->stav()) . '&thinsp;Kč';
    // Stejná částka (vč. kurzové rezervy), jaká jde do QR kódu, ať se výpis a QR nerozejdou.
    $castkaEUR = Finance::formatujCastku($u->finance()->dejCastkuProQrPlatbuVEurech()) . '&thinsp;€';
}

?>

<div class="stranka">

    <h1>Přehled financí</h1>
    <p>V následujícím přehledu vidíš seznam všech položek, které sis na GameConu objednal<?= $a ?>, s výslednými cenami
        po započítání všech slev. Pokud je tvůj celkový stav financí záporný, pokyny k <b>zaplacení</b> najdeš <a
            href="finance#placeni">úplně dole</a>.</p>


    <style>
        .tabVeci table {
            border-collapse: collapse;
        }

        .tabVeci table td {
            border-bottom: solid 1px #ddd;
            padding-right: 5px;
        }

        .tabVeci table td:last-child {
            width: 20px;
        }

        .tabVeci table .objednavky--polozka td:first-child {
            padding-left: 1em;
        }

        .payment-methods {
            display: grid;
            gap: 24px;
            margin-top: 16px;
        }

        .payment-methods__switch {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .payment-methods__switch-button {
            padding: 8px 14px;
            border: 1px solid #E22630;
            background-color: #E22630;
            color: #fff;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            cursor: pointer;
        }

        .payment-methods__switch-button.is-aktivni,
        .payment-methods__switch-button[aria-pressed="true"] {
            border-color: #10111A;
            background-color: #10111A;
        }

        .payment-methods__varovani {
            padding: 14px 18px;
            border: 2px solid #f67f00;
            border-radius: 16px;
            background-color: rgba(245, 228, 150, 0.75);
            color: #10111A;
            line-height: 1.6;
        }

        .payment-methods__varovani strong:first-child {
            display: block;
            color: #b35c00;
        }

        .payment-method {
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 16px;
            background: #fafafa;
        }

        .payment-method[hidden] {
            display: none;
        }

        .payment-method__title {
            margin: 0 0 12px;
        }

        .payment-method__content {
            display: grid;
            grid-template-columns: minmax(240px, 1fr) auto;
            gap: 24px;
            align-items: center;
        }

        .payment-method__details {
            line-height: 1.8;
        }

        .payment-method__qr {
            text-align: center;
        }

        .payment-method__qr img {
            display: block;
            width: min(100%, 300px);
            height: auto;
            margin: 0 auto;
        }

        @media (max-width: 760px) {
            .payment-method__content {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <div style="float:left;width:250px;margin-bottom:24px; margin-right: 50px" class="tabVeci">
        <h2>Objednané věci</h2>
        <?= $veci->formatForHtml(positivePrices: true) ?>
    </div>

    <?php if ($slevyA || $slevyV) { ?>
        <div style="float:left">
            <h2>Bonusy</h2>
            <ul><?= trim($slevyA . $slevyV) ?></ul>
        </div>
    <?php } ?>

    <div style="clear:both"></div>

    <?php
    $qrKodProCeskouPlatbu = $u->finance()->dejQrKodProCeskouPlatbu();
    $qrKodProSlovenskouPlatbu = $u->finance()->dejQrKodProSlovenskouPlatbu();
    $qrKodProSepaPlatbu = $u->finance()->dejQrKodProSepaPlatbu();
    $jeVychoziCz = $vychoziTypQrPlatby === 'cz';
    $jeVychoziSk = $vychoziTypQrPlatby === 'sk';
    $jeVychoziSepa = $vychoziTypQrPlatby === 'sepa';
    // Koruny ze zahraničního účtu nejdou přes SEPA, odejdou jako zahraniční platba a banka si za ni strhne poplatek.
    $varovaniZahranicniPlatbaHtml = $jeVychoziCz
        ? ''
        : <<<'HTML'
            <div class="payment-methods__varovani" role="note">
                <strong>Platíš ze zahraničního účtu? Pozor na poplatek.</strong>
                Koruny ze zahraničního účtu nejsou platba SEPA a banka si za ně strhne poplatek.
                Ze slovenského účtu plať přes <strong>SK</strong> (v eurech), z účtu v jiné zemi EU / SEPA přes <strong>SEPA</strong> (v eurech),
                v korunách (<strong>CZ</strong>) jen z českého účtu.
            </div>
            HTML;
    $poznamkaCeskaPlatbaHtml = '<br><small class="poznamka">V korunách plať jen z českého účtu. Ze zahraničního použij SK nebo SEPA v eurech, jinak si banka strhne poplatek.</small>';
    ?>

    <?php if (!$zaplaceno): ?>
        <h2 id="placeni">Platba</h2>
        <div class="payment-methods" data-qr-prepinac-plateb="<?= $vychoziTypQrPlatby ?>">
            <?= $varovaniZahranicniPlatbaHtml ?>
            <div class="payment-methods__switch" aria-label="Výběr QR platby">
                <button type="button"
                        class="payment-methods__switch-button<?= $jeVychoziCz ? ' is-aktivni' : '' ?>"
                        data-qr-tlacitko="cz"
                        aria-pressed="<?= $jeVychoziCz ? 'true' : 'false' ?>">
                    CZ
                </button>
                <button type="button"
                        class="payment-methods__switch-button<?= $jeVychoziSk ? ' is-aktivni' : '' ?>"
                        data-qr-tlacitko="sk"
                        aria-pressed="<?= $jeVychoziSk ? 'true' : 'false' ?>">
                    SK
                </button>
                <button type="button"
                        class="payment-methods__switch-button<?= $jeVychoziSepa ? ' is-aktivni' : '' ?>"
                        data-qr-tlacitko="sepa"
                        aria-pressed="<?= $jeVychoziSepa ? 'true' : 'false' ?>">
                    SEPA
                </button>
            </div>

            <section class="payment-method" data-qr-karta="cz"<?= $jeVychoziCz ? '' : ' hidden' ?>>
                <h3 class="payment-method__title">Platba (CZ)</h3>
                <div class="payment-method__content">
                    <div class="payment-method__details">
                        <strong>Číslo účtu:</strong> <?= UCET_CZ ?><br>
                        <strong>Variabilní symbol:</strong> <?= $uid ?><br>
                        <strong>Částka k zaplacení:</strong> <?= $castkaCZ ?>
                        <?= $poznamkaCeskaPlatbaHtml ?>
                    </div>
                    <?php if ($qrKodProCeskouPlatbu !== null): ?>
                        <div class="payment-method__qr">
                            <img src="<?= $qrKodProCeskouPlatbu->getDataUri() ?>" alt="qrPlatbaCz">
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="payment-method" data-qr-karta="sk"<?= $jeVychoziSk ? '' : ' hidden' ?>>
                <h3 class="payment-method__title">Platba (SK)</h3>
                <div class="payment-method__content">
                    <div class="payment-method__details">
                        <strong>IBAN:</strong> <?= IBAN ?><br>
                        <strong>BIC/SWIFT:</strong> <?= BIC_SWIFT ?><br>
                        <strong>Reference platby:</strong> VS:<?= $uid ?><br>
                        <strong>Částka k zaplacení:</strong> <?= $castkaEUR ?>
                        <br><small class="poznamka">Částka v eurech zahrnuje kurzovou rezervu, nemusí proto přesně odpovídat aktuálnímu kurzu. Případný přeplatek ti zůstane na GC účtu nebo ti ho rádi vrátíme.</small>
                    </div>
                    <?php if ($qrKodProSlovenskouPlatbu !== null): ?>
                        <div class="payment-method__qr">
                            <img src="<?= $qrKodProSlovenskouPlatbu->getDataUri() ?>" alt="qrPlatbaSk">
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="payment-method" data-qr-karta="sepa"<?= $jeVychoziSepa ? '' : ' hidden' ?>>
                <h3 class="payment-method__title">Platba (SEPA)</h3>
                <div class="payment-method__content">
                    <div class="payment-method__details">
                        <strong>IBAN:</strong> <?= IBAN ?><br>
                        <strong>BIC/SWIFT:</strong> <?= BIC_SWIFT ?><br>
                        <strong>Reference platby:</strong> VS:<?= $uid ?><br>
                        <strong>Částka k zaplacení:</strong> <?= $castkaEUR ?>
                        <br><small class="poznamka">Částka v eurech zahrnuje kurzovou rezervu, nemusí proto přesně odpovídat aktuálnímu kurzu. Případný přeplatek ti zůstane na GC účtu nebo ti ho rádi vrátíme.</small>
                    </div>
                    <div class="payment-method__qr">
                        <img src="<?= $qrKodProSepaPlatbu->getDataUri() ?>" alt="qrPlatbaSepa">
                    </div>
                </div>
            </section>
        </div>

        <?php if (pred($nejpozdejiZaplatitDo)): ?>
            <p>
                GameCon je nutné zaplatit převodem <strong>do <?= $limit ?></strong> (tento den musejí být peníze na účtu GameConu). Platíš celkem
                <strong><?= $castkaCZ ?><span data-qr-eur-text<?= $jeVychoziCz ? ' hidden' : '' ?>> / <?= $castkaEUR ?></span></strong>, přesné údaje o platbě nalezneš výše.
                <span data-qr-eur-text<?= $jeVychoziCz ? ' hidden' : '' ?>>Eurová částka zahrnuje kurzovou rezervu, nemusí proto přesně odpovídat aktuálnímu kurzu; případný přeplatek ti zůstane na GC účtu nebo ti ho rádi vrátíme.</span>
            </p>

            <?php if (pred($nejpozdejiZaplatitDo) && !$u->maPravoNerusitObjednavky()): ?>
                <ul class="seznam-bez-okraje">
                    <li class="poznamka">Při pozdější platbě tě systém dne
                        <strong><?= datum3($nejpozdejiZaplatitDo, Jazyk::CESTINA) ?></strong> automaticky odhlásí.
                    </li>
                    <li class="poznamka">
                        Peníze navíc můžeš využít na přihlášení aktivit na GameConu a přeplatek ti po GameConu rádi vrátíme.
                    </li>
                </ul>
            <?php else: ?>
                <ul class="seznam-bez-okraje">
                    <li class="poznamka">Při pozdější platbě tě systém dne
                        <strong><?= datum3($nejpozdejiZaplatitDo, Jazyk::CESTINA) ?></strong> automaticky odhlásí.
                    </li>
                    <li class="poznamka">
                        Peníze navíc můžeš využít na přihlášení aktivit na GameConu a přeplatek ti po GameConu rádi vrátíme.
                    </li>
                </ul>
            <?php endif; ?>
        <?php else: ?>
            <p>
                Zaplatit můžeš převodem nebo na místě. Platíš celkem
                <strong><?= $castkaCZ ?><span data-qr-eur-text<?= $jeVychoziCz ? ' hidden' : '' ?>> / <?= $castkaEUR ?></span></strong>, přesné údaje o platbě nalezneš výše.
                <span data-qr-eur-text<?= $jeVychoziCz ? ' hidden' : '' ?>>Eurová částka zahrnuje kurzovou rezervu, nemusí proto přesně odpovídat aktuálnímu kurzu; případný přeplatek ti zůstane na GC účtu nebo ti ho rádi vrátíme.</span>
            </p>
            <ul class="seznam-bez-okraje">
                <li class="poznamka">
                    Peníze navíc můžeš využít na přihlášení aktivit na GameConu a přeplatek ti po GameConu rádi vrátíme.
                </li>
            </ul>
        <?php endif; ?>
    <?php else: ?>
        <h2 id="placeni">Platba</h2>
        <p>
            Všechny tvoje pohledávky jsou <strong style="color:green">v pořádku zaplaceny</strong>, není potřeba nic
            platit. Pokud si ale chceš dokupovat aktivity na místě se slevou nebo bez nutnosti používat hotovost,
            můžeš si samozřejmě kdykoli převést peníze do zásoby:
        </p>
        <div class="payment-methods" data-qr-prepinac-plateb="<?= $vychoziTypQrPlatby ?>">
            <?= $varovaniZahranicniPlatbaHtml ?>
            <div class="payment-methods__switch" aria-label="Výběr QR platby">
                <button type="button"
                        class="payment-methods__switch-button<?= $jeVychoziCz ? ' is-aktivni' : '' ?>"
                        data-qr-tlacitko="cz"
                        aria-pressed="<?= $jeVychoziCz ? 'true' : 'false' ?>">
                    CZ
                </button>
                <button type="button"
                        class="payment-methods__switch-button<?= $jeVychoziSk ? ' is-aktivni' : '' ?>"
                        data-qr-tlacitko="sk"
                        aria-pressed="<?= $jeVychoziSk ? 'true' : 'false' ?>">
                    SK
                </button>
                <button type="button"
                        class="payment-methods__switch-button<?= $jeVychoziSepa ? ' is-aktivni' : '' ?>"
                        data-qr-tlacitko="sepa"
                        aria-pressed="<?= $jeVychoziSepa ? 'true' : 'false' ?>">
                    SEPA
                </button>
            </div>

            <section class="payment-method" data-qr-karta="cz"<?= $jeVychoziCz ? '' : ' hidden' ?>>
                <h3 class="payment-method__title">Platba (CZ)</h3>
                <div class="payment-method__content">
                    <div class="payment-method__details">
                        <strong>Číslo účtu:</strong> <?= UCET_CZ ?><br>
                        <strong>Variabilní symbol:</strong> <?= $uid ?>
                        <?= $poznamkaCeskaPlatbaHtml ?>
                    </div>
                    <?php if ($qrKodProCeskouPlatbu !== null): ?>
                        <div class="payment-method__qr">
                            <img src="<?= $qrKodProCeskouPlatbu->getDataUri() ?>" alt="qrPlatbaCz">
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="payment-method" data-qr-karta="sk"<?= $jeVychoziSk ? '' : ' hidden' ?>>
                <h3 class="payment-method__title">Platba (SK)</h3>
                <div class="payment-method__content">
                    <div class="payment-method__details">
                        <strong>IBAN:</strong> <?= IBAN ?><br>
                        <strong>BIC/SWIFT:</strong> <?= BIC_SWIFT ?><br>
                        <strong>Reference platby:</strong> VS:<?= $uid ?><br>
                    </div>
                    <?php if ($qrKodProSlovenskouPlatbu !== null): ?>
                        <div class="payment-method__qr">
                            <img src="<?= $qrKodProSlovenskouPlatbu->getDataUri() ?>" alt="qrPlatbaSk">
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="payment-method" data-qr-karta="sepa"<?= $jeVychoziSepa ? '' : ' hidden' ?>>
                <h3 class="payment-method__title">Platba (SEPA)</h3>
                <div class="payment-method__content">
                    <div class="payment-method__details">
                        <strong>IBAN:</strong> <?= IBAN ?><br>
                        <strong>BIC/SWIFT:</strong> <?= BIC_SWIFT ?><br>
                        <strong>Reference platby:</strong> VS:<?= $uid ?><br>
                    </div>
                    <div class="payment-method__qr">
                        <img src="<?= $qrKodProSepaPlatbu->getDataUri() ?>" alt="qrPlatbaSepa">
                    </div>
                </div>
            </section>
        </div>
    <?php endif; ?>

    <script src="soubory/qr-prepinac-plateb.js"></script>
