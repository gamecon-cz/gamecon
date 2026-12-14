<?php

use Gamecon\Admin\PosledniZmenaHtml;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;
use Gamecon\Kanaly\EmailovaSablona\StavPrekladuEmailu;
use Gamecon\Kanaly\EmailovaSablona\EditorSablonyHtml;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaKontrola;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaValidator;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaVykreslovac;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablonyKatalog;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\Kanaly\EmailovaSablona\NahledSablony;
use Gamecon\Kanaly\EmailovaSablona\ProblemSablony;
use Gamecon\Kanaly\EmailovaSablona\ProblemySablonHtml;
use Gamecon\Kanaly\EmailovaSablona\RozkladSymbolu;
use Gamecon\Kanaly\EmailovaSablona\SystemoveHodnotyProSablony;
use Gamecon\Kanaly\EmailovaSablona\UlozenaEmailovaSablona;
use Gamecon\Kanaly\EmailovaSablona\VysledekZkusebnihoEmailuEnum;
use Gamecon\Kanaly\EmailovaSablona\ZkusebniEmail;
use Gamecon\Kanaly\MailLogger;
use Gamecon\Kanaly\ZachytavacEmailu;
use Gamecon\XTemplate\XTemplate;

/**
 * Předmět a text e-mailů, které GameCon posílá
 *
 * nazev: Texty e-mailů
 * ikona: envelope-open-text
 * pravo: 105
 */

/**
 * @var Uzivatel $u
 * @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni
 */

$urlModulu        = 'web/emailove-sablony';
$repository       = new EmailovaSablonaRepository();
$systemoveHodnoty = new SystemoveHodnotyProSablony($systemoveNastaveni);
$validator        = new EmailovaSablonaValidator($systemoveHodnoty);

$kdoAKdyZmenil = static function (UlozenaEmailovaSablona $sablona): string {
    $kdy = $sablona->zmenenoKdy
        ? DateTimeCz::createFromInterface($sablona->zmenenoKdy)->formatCasNaMinutyStandard()
        : '';
    $kdo = Uzivatel::zId($sablona->zmenil ?? Uzivatel::SYSTEM)?->jmenoNick();

    return trim($kdy . ($kdo
            ? " ($kdo)"
            : ''));
};

$zmenaProSeznam = static function (?UlozenaEmailovaSablona $sablona): array {
    if ($sablona === null || $sablona->zmenenoKdy === null) {
        return ['trida' => '', 'obsah' => ''];
    }

    return [
        'trida' => 'hinted',
        'obsah' => PosledniZmenaHtml::bunka($sablona->zmenenoKdy, Uzivatel::zId($sablona->zmenil)),
    ];
};

$kodZUrl = get('kod');
if ($kodZUrl !== null) {
    $kod = KodEmailoveSablonyEnum::tryFrom((string)$kodZUrl);
    if ($kod === null || !EmailoveSablonyKatalog::existuje($kod)) {
        oznameniPresmeruj('Takový e-mail neznáme.', URL_ADMIN . '/' . $urlModulu, Chyba::CHYBA);
    }
    $definice = EmailoveSablonyKatalog::dej($kod);
    // Language of the wording being edited: Czech (required) or English (optional, only e-mails to participants)
    $jazykZneni = Jazyk::tryFrom((string)(get('jazyk') ?? Jazyk::CESTINA->value));
    if ($jazykZneni === null || !$definice->maVerziV($jazykZneni)) {
        oznameniPresmeruj('Tenhle e-mail v tom jazyce není.', URL_ADMIN . '/' . EmailovaSablonaKontrola::odkazNaEditaci($kod), Chyba::CHYBA);
    }
    $odkazNaZneni = EmailovaSablonaKontrola::odkazNaEditaci($kod, $jazykZneni);

    // The editor asks for a preview of text it is still typing, not yet saved
    if (get('nahled') !== null) {
        $nahlizenyPredmet = trim((string)post('predmet'));
        $nahlizenyText    = trim((string)post('text'));

        $vykresleno = (new NahledSablony(new EmailovaSablonaVykreslovac($systemoveHodnoty)))
            ->vykresli($definice, $nahlizenyPredmet, $nahlizenyText, $definice->ukazky());

        $nahled = new XTemplate(__DIR__ . '/emailove-sablony-nahled.xtpl');
        $nahled->assign('predmet', htmlspecialchars($vykresleno->predmet, ENT_QUOTES));
        // An HTML e-mail is shown in a sandboxed frame so its styles and scripts cannot touch the admin.
        $nahled->assign(
            'telo',
            $definice->jeHtml()
                ? '<iframe sandbox srcdoc="' . htmlspecialchars($vykresleno->textProEmail(), ENT_QUOTES) . '"></iframe>'
                : '<pre>' . htmlspecialchars($vykresleno->text, ENT_QUOTES) . '</pre>',
        );
        $nahled->parse('nahled');
        $nahled->out('nahled');

        // exit, not $BEZ_DEKORACE: the preview fragment is returned on its own, with nothing of the admin page around it
        exit;
    }

    // The editor sends the text it holds, saved or not, as a test to the e-mail of the admin who is logged in
    if (get('test') !== null) {
        $adresatTestu = (string)$u->mail();
        $chybyTestu   = $validator->validuj($definice, (string)post('predmet'), (string)post('text'));
        if ($adresatTestu === '') {
            $chybyTestu[] = 'U tvého účtu není vyplněný e-mail, není kam test poslat.';
        }

        $odpoved = ['ok' => false, 'zprava' => implode(' ', $chybyTestu)];
        if ($chybyTestu === []) {
            try {
                $vysledek = ZkusebniEmail::zGlobals()
                    ->odesli($definice, (string)post('predmet'), (string)post('text'), $adresatTestu);
                $odpoved  = match ($vysledek) {
                    // No full stop: it would look like the end of the address
                    VysledekZkusebnihoEmailuEnum::ODESLANO       => ['ok' => true, 'zprava' => "Test odeslán na $adresatTestu"],
                    VysledekZkusebnihoEmailuEnum::JEN_DO_SOUBORU => [
                        'ok'     => false,
                        'zprava' => "Na tomto prostředí se e-mail na $adresatTestu nedoručuje, jen se zapsal do souboru.",
                    ],
                    VysledekZkusebnihoEmailuEnum::NEODESLANO     => ['ok' => false, 'zprava' => 'E-mail se nepodařilo odeslat.'],
                };
            } catch (Throwable $chyba) {
                $odpoved['zprava'] = 'E-mail se neodeslal: ' . $chyba->getMessage();
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        // A message of the mail server may hold bytes that are not UTF-8, and without the flag the whole answer would be empty
        echo json_encode($odpoved, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        // exit, not $BEZ_DEKORACE: only the answer for the editor, with nothing of the admin page around it
        exit;
    }

    $jeVolitelneZneni = $jazykZneni !== Jazyk::CESTINA;

    if ($jeVolitelneZneni && post('smazat')) {
        $repository->smaz($kod, $jazykZneni);
        oznameniPresmeruj('Anglické znění smazáno, e-mail teď chodí česky', URL_ADMIN . '/' . $odkazNaZneni);
    }

    $problemy = EmailovaSablonaKontrola::zNastaveni($systemoveNastaveni)->najdiProblemy();
    $ulozena  = $repository->dej($kod, $jazykZneni);
    $predmet = $ulozena?->predmet ?? '';
    $text    = $ulozena?->text ?? '';
    $chyby   = [];

    if (post('ulozit')) {
        $predmet = (string)post('predmet');
        $text    = (string)post('text');
        // An empty optional wording means none: the e-mail goes out in Czech
        if ($jeVolitelneZneni && RozkladSymbolu::jePrazdny($predmet) && RozkladSymbolu::jePrazdny($text)) {
            $repository->smaz($kod, $jazykZneni);
            oznameniPresmeruj('Anglické znění smazáno, e-mail teď chodí česky', URL_ADMIN . '/' . $odkazNaZneni);
        }
        $chyby   = $validator->validuj($definice, $predmet, $text);
        if ($chyby === []) {
            $repository->uloz($kod, $predmet, $text, $u->id(), $jazykZneni);
            oznameniPresmeruj('Text e-mailu uložen', URL_ADMIN . '/' . $odkazNaZneni);
        }
    }

    $prepinacJazyku = '';
    if ($definice->maAnglickouVerzi) {
        $odkazyJazyku = [];
        foreach ($definice->jazyky() as $jazykOdkazu) {
            $popisek        = match ($jazykOdkazu) {
                Jazyk::CESTINA    => 'Česky',
                Jazyk::ANGLICTINA => 'Anglicky' . ($repository->dej($kod, $jazykOdkazu) === null
                        ? ' (zatím není)'
                        : ''),
            };
            $odkazyJazyku[] = $jazykOdkazu === $jazykZneni
                ? '<strong>' . htmlspecialchars($popisek, ENT_QUOTES) . '</strong>'
                : '<a href="' . htmlspecialchars(EmailovaSablonaKontrola::odkazNaEditaci($kod, $jazykOdkazu), ENT_QUOTES) . '">'
                  . htmlspecialchars($popisek, ENT_QUOTES) . '</a>';
        }
        $prepinacJazyku = '<p class="emailoveSablony_jazyky">Znění: ' . implode(' | ', $odkazyJazyku) . '</p>';
        if ($jeVolitelneZneni) {
            $prepinacJazyku .= '<p>Anglické znění dostane ten, kdo má na webu (u svého účtu) zvolenou angličtinu.'
                . ' Bez anglického znění mu e-mail přijde česky. Smazat ho jde tlačítkem pod editorem.</p>';
            $ceske = $repository->dej($kod);
            if (StavPrekladuEmailu::getStav($ceske, $repository->dej($kod, $jazykZneni)) === StavPrekladu::ZASTARALY) {
                $prepinacJazyku .= '<div class="warning no-image"><strong>Anglické znění nejspíš neodpovídá českému.</strong>'
                    . ' České se změnilo ' . $ceske->zmenenoKdy->format('j. n. Y H:i') . ', tedy později než anglické.'
                    . ' Porovnej je a anglické znění ulož, i když v něm nic měnit nebudeš: uložením se varování zruší.</div>';
            }
            if ($ceske !== null) {
                $prepinacJazyku .= '<details class="emailoveSablony_ceskeZneni"><summary>České znění pro srovnání</summary>'
                    . '<p>Předmět: <strong>' . htmlspecialchars($ceske->predmet, ENT_QUOTES) . '</strong></p>'
                    . '<pre style="white-space: pre-wrap">' . htmlspecialchars($ceske->text, ENT_QUOTES) . '</pre></details>';
            }
        }
    }

    $smazani = $jeVolitelneZneni && $ulozena !== null
        ? '<form method="post" onsubmit="return confirm(\'Smazat anglické znění? E-mail pak bude chodit všem česky.\')">'
          . '<input type="hidden" name="smazat" value="1"><input type="submit" value="Smazat anglické znění"></form>'
        : '';

    // Another tab may have changed the text meanwhile; without this, Back would show the old version.
    header('Cache-Control: no-store');

    $sablonaStranky = new XTemplate(__DIR__ . '/emailove-sablony-detail.xtpl');
    $sablonaStranky->assign([
        'nazevSloupcePosledniZmena' => PosledniZmenaHtml::NAZEV_SLOUPCE,
        'problemy'   => ProblemySablonHtml::vykresli(array_values(array_filter(
            $problemy,
            static fn(ProblemSablony $problem) => $problem->kod === $kod,
        ))),
        'nazev'      => htmlspecialchars($definice->nazev, ENT_QUOTES),
        'skupina'    => htmlspecialchars($definice->skupina, ENT_QUOTES),
        'kdyOdchazi' => htmlspecialchars($definice->kdyOdchazi, ENT_QUOTES),
        'prijemce'   => htmlspecialchars($definice->prijemce, ENT_QUOTES),
        'format'     => $definice->jeHtml()
            ? 'HTML (nové řádky se převedou na odřádkování, odkazy a tučné písmo jde psát značkami)'
            : 'prostý text',
        'zmeneno'    => $ulozena
            ? htmlspecialchars($kdoAKdyZmenil($ulozena), ENT_QUOTES)
            : 'nikdy',
        'jazyky'     => $prepinacJazyku,
        'smazani'    => $smazani,
        'editor'     => (new EditorSablonyHtml($systemoveHodnoty))->vykresli(
            $definice,
            $predmet,
            $text,
            $chyby,
            $odkazNaZneni . '&nahled',
            $urlModulu,
            'Zpět na seznam e-mailů',
            $odkazNaZneni . '&test',
            $u->mail() ?: null,
            ZachytavacEmailu::zGlobals()->getUrl(),
        ),
    ]);
    $sablonaStranky->parse('detail');
    $sablonaStranky->out('detail');

    return;
}

$problemy       = EmailovaSablonaKontrola::zNastaveni($systemoveNastaveni)->najdiProblemy();
$sablonaStranky = new XTemplate(__DIR__ . '/emailove-sablony.xtpl');
$sablonaStranky->assign('problemy', ProblemySablonHtml::vykresli($problemy));
$sablonaStranky->assign('nazevSloupcePosledniZmena', PosledniZmenaHtml::NAZEV_SLOUPCE);
$sablonaStranky->assign('urlModulu', $urlModulu);

$rocnik = $systemoveNastaveni->rocnik();
$sablonaStranky->assign([
    'nazevSloupceOdeslano'    => 'Odesláno',
    'napovedaSloupceOdeslano' => htmlspecialchars(
        "Odeslané e-maily z tohoto textu v ročníku $rocnik. Počítá se od chvíle, kdy se k odeslanému e-mailu začal"
        . ' zapisovat kód textu, dřívější e-maily se nezapočítají.',
        ENT_QUOTES,
    ),
]);
$odeslanoPodleSablon = MailLogger::zGlobals()->souhrnPodleSablon($rocnik);

$ulozene          = $repository->vsechny();
$ulozeneAnglicky  = $repository->vsechny(Jazyk::ANGLICTINA);
$kodyProblemovych = array_flip(array_map(
    static fn(ProblemSablony $problem) => $problem->kod->value,
    $problemy,
));

$definicePodleSkupin = [];
foreach (EmailoveSablonyKatalog::vsechny() as $definice) {
    $definicePodleSkupin[$definice->skupina][] = $definice;
}

foreach ($definicePodleSkupin as $skupina => $definiceSkupiny) {
    $sablonaStranky->assign('skupina', htmlspecialchars($skupina, ENT_QUOTES));
    foreach ($definiceSkupiny as $definice) {
        $sablona  = $ulozene[$definice->kod->value] ?? null;
        $zmena    = $zmenaProSeznam($sablona);
        $odeslano = $odeslanoPodleSablon[$definice->kod->value] ?? ['odeslano' => 0, 'prijemcu' => 0, 'selhalo' => 0];
        $anglicky = '';
        if ($definice->maAnglickouVerzi) {
            $stavAnglickeho = StavPrekladuEmailu::getStav($sablona, $ulozeneAnglicky[$definice->kod->value] ?? null);
            $anglicky       = '<a href="' . htmlspecialchars(EmailovaSablonaKontrola::odkazNaEditaci($definice->kod, Jazyk::ANGLICTINA), ENT_QUOTES) . '"'
                . match ($stavAnglickeho) {
                    StavPrekladu::AKTUALNI  => ' title="Má anglické znění">ano',
                    StavPrekladu::ZASTARALY => ' title="České znění se změnilo později než anglické, anglické nejspíš neodpovídá"><strong>zkontrolovat</strong>',
                    StavPrekladu::CHYBI     => ' title="Anglické znění zatím není, anglicky mluvícím chodí česky">chybí',
                }
                . '</a>';
        }
        $sablonaStranky->assign([
            'anglicky'         => $anglicky,
            'kod'              => htmlspecialchars($definice->kod->value, ENT_QUOTES),
            'odkaz'            => htmlspecialchars(EmailovaSablonaKontrola::odkazNaEditaci($definice->kod), ENT_QUOTES),
            'nazev'            => htmlspecialchars($definice->nazev, ENT_QUOTES),
            'kdyOdchazi'       => htmlspecialchars($definice->kdyOdchazi, ENT_QUOTES),
            'prijemce'         => htmlspecialchars($definice->prijemce, ENT_QUOTES),
            'predmet'          => htmlspecialchars($sablona?->predmet ?? '(chybí)', ENT_QUOTES),
            'odeslano'         => $odeslano['odeslano'] . '&nbsp;×',
            'odeslanoNapoveda' => '<strong>Příjemců:</strong> ' . $odeslano['prijemcu']
                . '<br><strong>Selhalo:</strong> ' . $odeslano['selhalo'],
            'zmenenoTrida'     => $zmena['trida'],
            'zmenenoObsah'     => $zmena['obsah'],
            'problem'          => isset($kodyProblemovych[$definice->kod->value])
                ? '<span title="Text chybí nebo obsahuje hodnotu, která se nedosadí">⚠️</span> '
                : '',
        ]);
        $sablonaStranky->parse('seznam.skupina.sablona');
    }
    $sablonaStranky->parse('seznam.skupina');
}
$sablonaStranky->parse('seznam');
$sablonaStranky->out('seznam');
