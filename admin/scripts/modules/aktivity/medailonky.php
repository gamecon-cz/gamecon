<?php

/**
 * nazev: Medailonky
 * ikona: id-card
 * pravo: 105
 * submenu_group: 2
 * submenu_order: 2
 */

use Gamecon\Jazyk\Jazyk;
use Gamecon\Uzivatel\Medailonek;
use Gamecon\Uzivatel\MedailonekKeSchvaleni;
use Gamecon\Uzivatel\SchvaleniMedailonku;
use Gamecon\Web\EditorTextuPozadavek;
use Gamecon\Web\FotkaUzivatele;
use Gamecon\XTemplate\XTemplate;

// náhled textu v editoru; obrázky se do medailonku nevkládají, pod editorem nemá blok Obrázky
EditorTextuPozadavek::obslouzPokudJe();

if (post('noveId')) {
    dbInsertIgnore('medailonky', ['id_uzivatele' => post('noveId'), 'o_sobe' => '', 'drd' => '']);
    oznameni('vytvořeno', false);
    back(getCurrentUrlWithQuery(['id' => post('noveId')]));
}

if (get('id') !== null) {
    $idUzivatele = (int)get('id');
    $uzivatelMedailonku = $idUzivatele > 0
        ? Uzivatel::zId($idUzivatele)
        : null;
    if (!$uzivatelMedailonku) {
        oznameniPresmeruj("Uživatel s ID {$idUzivatele} neexistuje.", URL_ADMIN . '/aktivity/medailonky', Chyba::CHYBA);
    }

    // fotka patří uživateli, ne řádku v medailonkách, jde tedy nahrát i před založením medailonku
    $fotka = new FotkaUzivatele($uzivatelMedailonku);
    $fotka->zpracujPost();

    // text, který vypravěč poslal z Nastavení na webu
    $schvaleniMedailonku = new SchvaleniMedailonku($u);
    $schvaleniMedailonku->zpracujPost(jenUzivatel: $idUzivatele);
    $keSchvaleni = MedailonekKeSchvaleni::zUzivatele($idUzivatele);

    $medailonek = Medailonek::zId($idUzivatele);
    $medailonekForm = Medailonek::form($idUzivatele);
    if ($medailonek) {
        $medailonekForm->processPost();
    }

    $template = new XTemplate(__DIR__ . '/medailonky.xtpl');
    $template->assign([
        'idUzivatele'  => $idUzivatele,
        'jmeno'        => htmlspecialchars((string)$uzivatelMedailonku->jmenoNick()),
        'urlNaWebu'    => htmlspecialchars(URL_WEBU . '/' . $idUzivatele),
        'fotkaHtml'    => $fotka->getHtml(),
    ]);
    if ($keSchvaleni?->isCekajici()) {
        if ($schvaleniMedailonku->smiSchvalovat()) {
            $template->assign('schvaleniHtml', $schvaleniMedailonku->getHtml($keSchvaleni, 'aktivity/medailonky?id=' . $idUzivatele));
            $template->parse('medailonek.schvaleni');
        } else {
            $template->parse('medailonek.cekaNaSchvaleni');
        }
    }
    if ($medailonek) {
        $template->assign('formular', $medailonekForm->full());
        $template->parse('medailonek.formular');
    } else {
        $template->parse('medailonek.zalozit');
    }
    $template->parse('medailonek');
    $template->out('medailonek');

    return; // nezobrazovat věci níž
}

$template = new XTemplate(__DIR__ . '/medailonky.xtpl');
$cekajiciNaSchvaleni = array_map(
    static fn (MedailonekKeSchvaleni $keSchvaleni): int => $keSchvaleni->idUzivatele,
    MedailonekKeSchvaleni::cekajici(),
);
foreach (Medailonek::zVsech() as $medailonek) {
    assert($medailonek instanceof Medailonek);
    $uzivatelMedailonku = Uzivatel::zId($medailonek->idUzivatele());
    $template->assign('uzivatelId', $uzivatelMedailonku->id());
    // jméno i přezdívku si uživatel píše sám a XTemplate neescapuje
    $template->assign('jmenoNick', htmlspecialchars((string)$uzivatelMedailonku->jmenoNick()));
    $textOSobe = $medailonek->getTextOSobe();
    $template->assign('maPopisOSobe', $textOSobe->maText(Jazyk::CESTINA)
        ? '✅'
        : '❌'
    );
    $template->assign('oSobe', $textOSobe->getHtml(Jazyk::CESTINA));
    $template->assign('maPopisOSobeEn', $textOSobe->maText(Jazyk::ANGLICTINA)
        ? '✅'
        : '❌'
    );
    $template->assign('oSobeEn', $textOSobe->getHtml(Jazyk::ANGLICTINA));
    $template->assign('maDrdPopis', trim($medailonek->drd()) !== ''
        ? '✅'
        : '❌'
    );
    $template->assign('drdPopis', $medailonek->drd());
    $template->assign('keSchvaleni', in_array($medailonek->idUzivatele(), $cekajiciNaSchvaleni, true)
        ? '⏳'
        : '');
    $template->assign('maFotku', $uzivatelMedailonku->fotka()
        ? '✅'
        : '❌'
    );
    $template->assign('medailonek', $medailonek);
    $template->parse('medailonky.radek');
}
$template->parse('medailonky');
$template->out('medailonky');
