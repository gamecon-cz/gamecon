<?php

declare(strict_types=1);

namespace Gamecon\Aktivita\OnlinePrezence;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\AktivitaPrezence;
use Gamecon\Aktivita\RazitkoPosledniZmenyPrihlaseni;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Aktivita\ZmenaPrihlaseni;
use Gamecon\Aktivita\ZmenaStavuAktivity;
use Gamecon\Logger\LogUdalosti;
use Gamecon\Pravo;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Symfony\Component\Filesystem\Filesystem;

class OnlinePrezenceAjax
{
    public const AJAX = 'ajax';
    public const KEEP_ALIVE = 'keep-alive';
    public const POSLEDNI_ZMENY = 'posledni-zmeny';
    public const POCATECNI_STAV = 'pocatecni-stav';
    public const ODEMKNOUT_KONTAKTY = 'odemknout-kontakty';

    public const POSLEDNI_LOGY_AKTIVIT_AJAX_KLIC = 'posledni_logy_aktivit_ajax_klic';
    public const POSLEDNI_LOGY_UCASTNIKU_AJAX_KLIC = 'posledni_logy_ucastniku_ajax_klic';
    public const ID_AKTIVITY = 'id_aktivity';
    public const ID_UZIVATELE = 'id_uzivatele';
    public const ID_LOGU = 'id_logu';
    public const CAS_ZMENY = 'cas_zmeny';
    public const STAV_AKTIVITY = 'stav_aktivity';
    public const STAV_PRIHLASENI = 'stav_prihlaseni';
    public const HTML_UCASTNIKA = 'html_ucastnika';
    public const ZMENY_STAVU_AKTIVIT = 'zmeny_stavu_aktivit';
    public const ZMENY_PRIHLASENI = 'zmeny_prihlaseni';
    public const RAZITKO_POSLEDNI_ZMENY = 'razitko_posledni_zmeny';
    public const UCASTNICI_PRIDATELNI_DO_TIMESTAMP = 'ucastnici_pridatelni_do_timestamp';
    public const UCASTNICI_ODEBRATELNI_DO_TIMESTAMP = 'ucastnici_odebratelni_do_timestamp';
    public const ERRORS = 'errors';
    public const PRIHLASEN = 'prihlasen';
    public const CAS_POSLEDNI_ZMENY_PRIHLASENI = 'cas_posledni_zmeny_prihlaseni';
    public const AKTIVITA = 'aktivita';
    public const DORAZILI = 'dorazili';

    private const POLE_OMNIBOXU = ['id', 'jmenoNick', 'mail', 'zustatek', 'gcPritomen'];

    public static function dejUrlAkcePosledniZmeny(): string
    {
        return getCurrentUrlWithQuery([
            self::AJAX => 1,
            'akce'     => self::POSLEDNI_ZMENY,
        ]);
    }

    public static function dejUrlAkceKeepAlive(): string
    {
        return getCurrentUrlWithQuery([
            self::AJAX => 1,
            'akce'     => self::KEEP_ALIVE,
        ]);
    }

    public static function dejUrlAkcePocatecniStav(): string
    {
        return getCurrentUrlWithQuery([
            self::AJAX => 1,
            'akce'     => self::POCATECNI_STAV,
        ]);
    }

    /**
     * @var OnlinePrezenceHtml
     */
    private $onlinePrezenceHtml;
    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var SystemoveNastaveni
     */
    private $systemoveNastaveni;
    /**
     * @var bool
     */
    private $testujeme;

    public function __construct(
        OnlinePrezenceHtml $onlinePrezenceHtml,
        Filesystem $filesystem,
        SystemoveNastaveni $systemoveNastaveni,
        bool $testujeme,
    ) {
        $this->onlinePrezenceHtml = $onlinePrezenceHtml;
        $this->filesystem = $filesystem;
        $this->systemoveNastaveni = $systemoveNastaveni;
        $this->testujeme = $testujeme;
    }

    public function odbavAjax(\Uzivatel $vypravec)
    {
        if (! post(self::AJAX) && ! get(self::AJAX)) {
            return false;
        }

        if (get('akce') === self::KEEP_ALIVE) {
            $this->echoJson([]);

            return true;
        }

        if (! $this->smiPracovatSeZadanymiAktivitami($vypravec)) {
            $this->echoErrorJson('Nemáš oprávnění k prezenci této aktivity');

            return true;
        }

        if (get('akce') === self::POCATECNI_STAV) {
            $this->ajaxDejPocatecniStav($vypravec);

            return true;
        }

        if (get('akce') === self::POSLEDNI_ZMENY) {
            $this->ajaxDejPosledniZmeny(
                (array) post(self::POSLEDNI_LOGY_AKTIVIT_AJAX_KLIC),
                (array) post(self::POSLEDNI_LOGY_UCASTNIKU_AJAX_KLIC),
                $vypravec,
            );

            return true;
        }

        if (post('akce') === self::ODEMKNOUT_KONTAKTY) {
            $this->ajaxOdemknoutKontakty($vypravec, (int) post('idAktivity'));

            return true;
        }

        if (post('akce') === 'uzavrit') {
            $this->ajaxUzavritAktivitu((int) post('id'), $vypravec);

            return true;
        }

        if (post('akce') === 'zmenitPritomnostUcastnika') {
            $zdaDorazil = post('dorazil');
            if ($zdaDorazil !== null) {
                $zdaDorazil = (bool) $zdaDorazil;
            }
            $this->ajaxZmenitPritomnostUcastnika(
                $vypravec,
                (int) post('idUcastnika'),
                (int) post('idAktivity'),
                $zdaDorazil,
            );

            return true;
        }

        if (post('prezenceAktivity')) {
            $this->ajaxUlozPrezenci(
                (int) post('prezenceAktivity'),
                array_keys(post('zdaDorazil') ?: []),
                $vypravec,
            );

            return true;
        }

        if (get('omnibox')) {
            $this->ajaxOmnibox(
                $vypravec,
                (int) get('idAktivity'),
                (string) get('term') ?: '',
                array_intersect((array) get('dataVOdpovedi'), self::POLE_OMNIBOXU),
                array_intersect((array) get('labelSlozenZ'), self::POLE_OMNIBOXU),
            );

            return true;
        }

        $this->echoErrorJson('Neznámý AJAX požadavek');

        return true;
    }

    /**
     * Prezence ukazuje kontakty a zůstatky účastníků, cizí aktivitu proto nestačí znát podle ID.
     */
    private function smiPracovatSeZadanymiAktivitami(\Uzivatel $vypravec): bool
    {
        if ($this->testujeme
            || $vypravec->maPravo(Pravo::ADMINISTRACE_PREZENCE)
            || $vypravec->jeOrganizator()
        ) {
            return true;
        }

        // požadavky na změny posílají ID aktivit jako klíče polí
        $idAktivit = [
            post('idAktivity'),
            get('idAktivity'),
            post('id'),
            post('prezenceAktivity'),
            ...array_values((array) post('id_aktivit')),
            ...array_keys((array) post(self::POSLEDNI_LOGY_AKTIVIT_AJAX_KLIC)),
            ...array_keys((array) post(self::POSLEDNI_LOGY_UCASTNIKU_AJAX_KLIC)),
        ];
        foreach (array_filter($idAktivit) as $idAktivity) {
            $aktivita = Aktivita::zId((int) $idAktivity, true);
            if ($aktivita && ! $aktivita->maOrganizatora($vypravec)) {
                return false;
            }
        }

        return true;
    }

    private function ajaxOdemknoutKontakty(\Uzivatel $vypravec, int $idAktivity): void
    {
        $aktivita = Aktivita::zId($idAktivity, true);
        if (! $aktivita) {
            $this->echoErrorJson('Aktivita neexistuje');

            return;
        }

        // Bez této kontroly by stačilo poslat cizí ID aktivity a odemknout si
        // kontakty na akci, se kterou nemám nic společného.
        if (! $aktivita->maOrganizatora($vypravec) && ! $vypravec->jeOrganizator()) {
            $this->echoErrorJson('Nemáš oprávnění zobrazit kontakty této aktivity');

            return;
        }

        $this->dejPotvrzeniZobrazeniKontaktu()->potvrd($vypravec, $idAktivity);

        // Řádky se překreslují až tady, po potvrzení – v týž request už session
        // příznak platí, takže vzniknou rovnou s odemčenými kontakty a klient
        // je jen vymění. Kdyby se posílaly jen "ok", musel by se reload.
        $prihlaseni = $aktivita->prihlaseni();
        $ucastniciHtml = [];
        foreach (array_merge($prihlaseni, $aktivita->seznamSledujicich()) as $ucastnik) {
            $ucastniciHtml[] = [
                self::ID_UZIVATELE   => (int) $ucastnik->id(),
                self::HTML_UCASTNIKA => $this->onlinePrezenceHtml->sestavHmlUcastnikaAktivity(
                    $ucastnik,
                    $aktivita,
                    $vypravec,
                    $aktivita->stavPrihlaseni($ucastnik),
                ),
            ];
        }

        $emaily = [];
        foreach ($prihlaseni as $ucastnik) {
            $email = trim((string) $ucastnik->mail());
            if ($email !== '') {
                $emaily[] = $email;
            }
        }

        $this->echoJson([
            self::ID_AKTIVITY => $idAktivity,
            'ucastnici'       => $ucastniciHtml,
            'emaily'          => $emaily,
        ]);
    }

    private function dejPotvrzeniZobrazeniKontaktu(): PotvrzeniZobrazeniKontaktu
    {
        return new PotvrzeniZobrazeniKontaktu(new LogUdalosti());
    }

    private function ajaxDejPocatecniStav(\Uzivatel $vypravec): void
    {
        $idAktivit = (array) post('id_aktivit');

        $aktivitProJson = [];
        foreach ($idAktivit as $idAktivity) {
            $aktivita = Aktivita::zId((int) $idAktivity, true);
            if (! $aktivita) {
                continue;
            }

            $konec = $aktivita->konec();
            $zmenaStavuAktivity = $aktivita->posledniZmenaStavuAktivity();
            $editovatelnaOdTimestamp = $this->dejEditovatelnaOdTimestamp($aktivita);

            $ucastniciHtml = [];
            $emaily = [];
            $prihlaseni = $aktivita->prihlaseni();
            $sledujici = $aktivita->seznamSledujicich();
            $vsichniUcastnici = array_merge($prihlaseni, $sledujici);

            foreach ($vsichniUcastnici as $ucastnik) {
                $ucastniciHtml[] = [
                    self::ID_UZIVATELE   => (int) $ucastnik->id(),
                    self::HTML_UCASTNIKA => $this->onlinePrezenceHtml->sestavHmlUcastnikaAktivity(
                        $ucastnik,
                        $aktivita,
                        $vypravec,
                        $aktivita->stavPrihlaseni($ucastnik),
                    ),
                    self::STAV_PRIHLASENI => $this->dejStavPrihlaseniProJs($aktivita, $ucastnik),
                ];
            }

            if ($this->dejPotvrzeniZobrazeniKontaktu()->jePotvrzeno((int) $idAktivity)) {
                foreach ($prihlaseni as $ucastnik) {
                    $email = trim((string) $ucastnik->mail());
                    if ($email !== '') {
                        $emaily[] = $email;
                    }
                }
            }

            $aktivitProJson[] = [
                self::ID_AKTIVITY                        => (int) $idAktivity,
                'editovatelna_od_timestamp'              => $editovatelnaOdTimestamp,
                'konec_aktivity_v_timestamp'             => $konec ? $konec->getTimestamp() : null,
                self::UCASTNICI_PRIDATELNI_DO_TIMESTAMP  => $this->ucastniciPridatelniDoTimestamp($vypravec, $aktivita),
                self::UCASTNICI_ODEBRATELNI_DO_TIMESTAMP => $this->ucastniciOdebratelniDoTimestamp($vypravec, $aktivita),
                'cas_posledni_zmeny_stavu_aktivity'      => $zmenaStavuAktivity ? $zmenaStavuAktivity->casZmenyProJs() : '',
                self::STAV_AKTIVITY                      => $zmenaStavuAktivity ? $zmenaStavuAktivity->stavAktivityProJs() : '',
                self::ID_LOGU                            => $zmenaStavuAktivity ? $zmenaStavuAktivity->idLogu() : 0,
                'ucastnici'                              => $ucastniciHtml,
                'emaily'                                 => $emaily,
            ];
        }

        $organizovaneAktivity = array_filter(
            array_map(
                static fn ($idAktivity) => Aktivita::zId((int) $idAktivity, true),
                $idAktivit,
            ),
        );

        $razitkoPosledniZmeny = new RazitkoPosledniZmenyPrihlaseni(
            $vypravec,
            Aktivita::posledniZmenaStavuAktivit($organizovaneAktivity),
            AktivitaPrezence::posledniZmenaPrihlaseniAktivit(
                null,
                $organizovaneAktivity,
            ),
            $this->filesystem,
            self::RAZITKO_POSLEDNI_ZMENY,
        );

        $this->echoJson([
            'aktivity'                   => $aktivitProJson,
            self::RAZITKO_POSLEDNI_ZMENY => $razitkoPosledniZmeny->dejPotvrzeneRazitkoPosledniZmeny(),
        ]);
    }

    private function dejStavPrihlaseniProJs(Aktivita $aktivita, \Uzivatel $ucastnik): string
    {
        $zmenaPrihlaseni = $aktivita->dejPrezenci()->posledniZmenaPrihlaseni($ucastnik);

        return $zmenaPrihlaseni ? $zmenaPrihlaseni->typPrezenceProJs() : '';
    }

    private function dejEditovatelnaOdTimestamp(Aktivita $aktivita): int
    {
        $zacatek = $aktivita->zacatek();
        if (! $zacatek) {
            return 0;
        }
        $hnedEditovatelnaSeZacatkemDo = (clone $zacatek)
            ->modify("-{$this->systemoveNastaveni->aktivitaEditovatelnaXMinutPredJejimZacatkem()} minutes");

        return $hnedEditovatelnaSeZacatkemDo <= $this->systemoveNastaveni->ted()
            ? 0
            : time() + ($hnedEditovatelnaSeZacatkemDo->getTimestamp() - $this->systemoveNastaveni->ted()->getTimestamp());
    }

    /**
     * @param string[]     $posledniZnameStavyAktivit
     * @param string[][][] $idsPoslednichZnamychLoguUcastniku
     */
    private function ajaxDejPosledniZmeny(
        array $posledniZnameStavyAktivit,
        array $idsPoslednichZnamychLoguUcastniku,
        \Uzivatel $vypravec,
    ) {
        $zmenyStavuAktivitProJson = [];
        $nejnovejsiZmenyStavuAktivit = Aktivita::dejPosledniZmenyStavuAktivit($posledniZnameStavyAktivit);
        foreach ($nejnovejsiZmenyStavuAktivit->zmenyStavuAktivit() as $zmenaStavuAktivity) {
            $aktivita = Aktivita::zId($zmenaStavuAktivity->idAktivity(), true);
            $zmenyStavuAktivitProJson[] = [
                self::ID_AKTIVITY                        => $zmenaStavuAktivity->idAktivity(),
                self::ID_LOGU                            => $zmenaStavuAktivity->idLogu(),
                self::CAS_ZMENY                          => $zmenaStavuAktivity->casZmenyProJs(),
                self::STAV_AKTIVITY                      => $zmenaStavuAktivity->stavAktivityProJs(),
                self::UCASTNICI_PRIDATELNI_DO_TIMESTAMP  => $this->ucastniciPridatelniDoTimestamp($vypravec, $aktivita),
                self::UCASTNICI_ODEBRATELNI_DO_TIMESTAMP => $this->ucastniciOdebratelniDoTimestamp($vypravec, $aktivita),
            ];
        }

        $zmenyPrihlaseniProJson = [];
        $nejnovejsiZmenyPrihlaseni = AktivitaPrezence::dejPosledniZmenyPrezence($idsPoslednichZnamychLoguUcastniku);
        foreach ($nejnovejsiZmenyPrihlaseni->zmenyPrihlaseni() as $zmenaPrihlaseni) {
            $aktivita = Aktivita::zId($zmenaPrihlaseni->idAktivity(), true);
            if (! $aktivita) { // Stává se na betě, když se natvrdo odebírají aktivity
                if (! defined('TESTING') || ! TESTING) {
                    trigger_error(
                        "Nelze načíst aktivitu s ID {$zmenaPrihlaseni->idAktivity()}: " . var_export($zmenaPrihlaseni, true),
                        E_USER_WARNING,
                    );
                }
                continue;
            }
            $zmenyPrihlaseniProJson[] = [
                self::ID_AKTIVITY     => $zmenaPrihlaseni->idAktivity(),
                self::ID_UZIVATELE    => $zmenaPrihlaseni->idUzivatele(),
                self::ID_LOGU         => $zmenaPrihlaseni->idLogu(),
                self::CAS_ZMENY       => $zmenaPrihlaseni->casZmenyProJs(),
                self::STAV_PRIHLASENI => $zmenaPrihlaseni->typPrezenceProJs(),
                self::HTML_UCASTNIKA  => $this->onlinePrezenceHtml->sestavHmlUcastnikaAktivity(
                    \Uzivatel::zId($zmenaPrihlaseni->idUzivatele()),
                    $aktivita,
                    $vypravec,
                    $zmenaPrihlaseni->stavPrihlaseni(),
                ),
            ];
        }

        $this->echoJson([
            self::ZMENY_STAVU_AKTIVIT    => $zmenyStavuAktivitProJson,
            self::ZMENY_PRIHLASENI       => $zmenyPrihlaseniProJson,
            self::RAZITKO_POSLEDNI_ZMENY => $this->dejPotvrzeneRazitkoPosledniZmeny(
                $vypravec,
                $nejnovejsiZmenyStavuAktivit->posledniZmenaStavuAktivity(),
                $nejnovejsiZmenyPrihlaseni->posledniZmenaPrihlaseni(),
                true, // tyhle změny jsou opravdu ty poslední, takže jestli esxistuje nějaké staré, jiné razítko, tak ho chceme přepsat
            ),
        ]);
    }

    private function ajaxUzavritAktivitu(int $idAktivity, \Uzivatel $vypravec)
    {
        $aktivita = Aktivita::zId($idAktivity, true, $this->systemoveNastaveni);
        if (! $aktivita) {
            $this->echoErrorJson('Chybné ID aktivity ' . $idAktivity);

            return;
        }
        $aktivita->zamkni();
        $aktivita->dejPrezenci()->uloz($aktivita->dorazili(), $vypravec);
        $aktivita->uzavri();
        $aktivita->refresh();

        $this->echoJson(
            [
                self::UCASTNICI_PRIDATELNI_DO_TIMESTAMP  => $this->ucastniciPridatelniDoTimestamp($vypravec, $aktivita),
                self::UCASTNICI_ODEBRATELNI_DO_TIMESTAMP => $this->ucastniciOdebratelniDoTimestamp($vypravec, $aktivita),
            ],
        );
    }

    private function ucastniciPridatelniDoTimestamp(\Uzivatel $prihlasujici, Aktivita $aktivita): int
    {
        return $aktivita->ucastniciPridatelniDo($prihlasujici)->getTimestamp();
    }

    private function ucastniciOdebratelniDoTimestamp(\Uzivatel $odhlasujici, Aktivita $aktivita): int
    {
        return $aktivita->ucastniciOdebratelniDo($odhlasujici)->getTimestamp();
    }

    private function echoErrorJson(string $error): void
    {
        header('HTTP/1.1 400 Bad Request');
        $this->echoJson([
            self::ERRORS => [$error],
        ]);
    }

    private function echoJson(array $data): void
    {
        header('Content-Type: application/json');
        echo json_encode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * @throws \JsonException
     */
    private function ajaxZmenitPritomnostUcastnika(
        \Uzivatel $vypravec,
        int $idUcastnika,
        int $idAktivity,
        ?bool $dorazil,
    ) {
        $ucastnik = \Uzivatel::zId($idUcastnika);
        if (! $ucastnik) {
            $this->echoErrorJson('Chybné ID účastníka');

            return;
        }
        $aktivita = Aktivita::zId($idAktivity, true);
        if (! $aktivita) {
            $this->echoErrorJson('Chybné ID aktivity');

            return;
        }

        if ($dorazil === null) {
            $this->echoErrorJson('Chybějící příznak zda dorazil');

            return;
        }
        $vypravec = $this->dejVypravecePodleTestu($aktivita, $vypravec);

        $prezence = $aktivita->dejPrezenci();

        if ($dorazil) {
            try {
                $ignorovat = Aktivita::IGNOROVAT_LIMIT | Aktivita::IGNOROVAT_PRIHLASENI_NA_STEJNE_KOLO | Aktivita::STAV;
                $aktivita->zkontrolujZdaSeMuzePrihlasit(
                    $ucastnik,
                    $vypravec,
                    $this->testujeme
                        ? $ignorovat | Aktivita::DOPREDNE | Aktivita::ZPETNE
                        : $ignorovat,
                    true,
                    true,
                );
            } catch (\Chyba $chyba) {
                $this->echoErrorJson($chyba->getMessage());

                return;
            }
            $posledniZmenaPrihlaseni = $prezence->ulozZeDorazil($ucastnik, $vypravec);
        } else {
            try {
                $aktivita->zkontrolujZdaSeMuzeOdhlasit($ucastnik, $vypravec);
                $posledniZmenaPrihlaseni = $prezence->zrusZeDorazil($ucastnik, $vypravec);
            } catch (\Chyba $chyba) {
                $this->echoErrorJson($chyba->getMessage());

                return;
            }
        }

        if (! $posledniZmenaPrihlaseni) {
            $posledniZmenaPrihlaseni = $prezence->posledniZmenaPrihlaseni($ucastnik);
        }

        $jeNynidorazivsi = StavPrihlaseni::dorazilJakoCokoliv($posledniZmenaPrihlaseni->stavPrihlaseni());

        $this->echoJson([
            self::PRIHLASEN                     => $jeNynidorazivsi,
            self::CAS_POSLEDNI_ZMENY_PRIHLASENI => $posledniZmenaPrihlaseni->casZmenyProJs(),
            self::STAV_PRIHLASENI               => $posledniZmenaPrihlaseni->typPrezenceProJs(),
            self::ID_LOGU                       => $posledniZmenaPrihlaseni->idLogu(),
            self::RAZITKO_POSLEDNI_ZMENY        => $this->dejPotvrzeneRazitkoPosledniZmeny(
                $vypravec,
                null, // změna prezence nemění stav aktivity
                $posledniZmenaPrihlaseni,
                false, // kdyby se mezi uložením změn a zjišťováním razítka objevila jiná změna, tak nechceme razítko přepisovat
            ),
        ]);
    }

    private function dejPotvrzeneRazitkoPosledniZmeny(
        \Uzivatel $vypravec,
        ?ZmenaStavuAktivity $posledniZmenaStavuAktivity,
        ?ZmenaPrihlaseni $posledniZmenaPrihlaseni,
        bool $prepsatStare,
    ): string {
        return (new RazitkoPosledniZmenyPrihlaseni(
            $vypravec,
            $posledniZmenaStavuAktivity,
            $posledniZmenaPrihlaseni,
            $this->filesystem,
            self::RAZITKO_POSLEDNI_ZMENY
        ))->dejPotvrzeneRazitkoPosledniZmeny($prepsatStare);
    }

    public function dejVypravecePodleTestu(Aktivita $aktivita, \Uzivatel $vypravec): \Uzivatel
    {
        if (! $this->testujeme) {
            return $vypravec;
        }
        $organizatori = $aktivita->organizatori();

        return count($organizatori) > 0
            ? reset($organizatori) // první organizátor co padne pod ruku
            : $vypravec;
    }

    private function ajaxUlozPrezenci(int $idAktivity, array $idDorazivsich, \Uzivatel $vypravec)
    {
        $aktivita = Aktivita::zId($idAktivity, true);
        if (! $aktivita) {
            $this->echoErrorJson('Chybné ID aktivity' . $idAktivity);

            return;
        }
        $dorazili = \Uzivatel::zIds($idDorazivsich);
        $aktivita->dejPrezenci()->uloz($dorazili, $vypravec);

        $this->echoJson([
            self::AKTIVITA => $aktivita->rawDb(),
            self::DORAZILI => $dorazili,
        ]);
    }

    private function ajaxOmnibox(
        \Uzivatel $vypravec,
        int $idAktivity,
        string $term,
        array $dataVOdpovedi,
        ?array $labelSlozenZ,
    ) {
        $aktivita = Aktivita::zId($idAktivity, true);
        if (! $aktivita) {
            $this->echoErrorJson('Chybné ID aktivity ' . $idAktivity);

            return;
        }
        $omniboxData = omnibox(
            $term,
            true,
            $dataVOdpovedi,
            $labelSlozenZ,
            array_map(
                static function (\Uzivatel $prihlaseny) {
                    return (int) $prihlaseny->id();
                }, $aktivita->prihlaseni(),
            ),
            true,
            1, // znaky ovladame v JS pres minLength, v PHP uz to omezovat nechceme
        );
        foreach ($omniboxData as &$prihlasenyUzivatelOmnibox) {
            $prihlasenyUzivatel = \Uzivatel::zId($prihlasenyUzivatelOmnibox['value']);
            if (! $prihlasenyUzivatel) {
                continue;
            }
            $ucastnikHtml = $this->onlinePrezenceHtml->sestavHmlUcastnikaAktivity(
                $prihlasenyUzivatel,
                $aktivita,
                $vypravec,
                /* jenom zobrazeni - skutečné uložení, že dorazil, řešíme už po vybrání uživatele z omniboxu,
                   což je ještě před vykreslením účastníka */
                StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK,
            );
            $prihlasenyUzivatelOmnibox['html'] = $ucastnikHtml;
        }
        unset($prihlasenyUzivatelOmnibox);

        $this->echoJson($omniboxData);
    }
}
