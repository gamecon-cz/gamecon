<?php

declare(strict_types=1);

namespace Gamecon\Aktivita;

use Chyba;
use Gamecon\Admin\Modules\Aktivity\Import\Activities\ActivitiesImportSqlColumn;
use Gamecon\Admin\Modules\Aktivity\Import\Activities\ImportSqlMappedValuesChecker;
use Gamecon\Admin\Modules\Aktivity\Import\Activities\ImportValuesDescriber;
use Gamecon\Aktivita\OnlinePrezence\OnlinePrezenceHtml;
use Gamecon\Aktivita\AktivitaTym;
use Gamecon\Aktivita\SqlStruktura\AkceLokaceSqlStruktura;
use Gamecon\Aktivita\SqlStruktura\AkceSeznamSqlStruktura as Sql;
use Gamecon\Cache\ProgramStaticFileGenerator;
use Gamecon\Cache\ProgramStaticFileType;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Cas\DateTimeGamecon;
use Gamecon\Exceptions\ChybaKolizeAktivit;
use Gamecon\Cas\DatumVJazyce;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\Preklad;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablony;
use Gamecon\Kanaly\EmailovaSablona\HodnotyEmailuVJazyce;
use Gamecon\Kostymy\PujcovnaKostymu;
use Gamecon\Pravo;
use Gamecon\PrednacitaniTrait;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Uzivatel\Pohlavi;
use Gamecon\Vyjimkovac\Vyjimkovac;
use Gamecon\Web\Urls;
use Gamecon\XTemplate\XTemplate;
use Granam\RemoveDiacritics\RemoveDiacritics;
use Symfony\Component\Filesystem\Filesystem;
use Uzivatel;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;




// todo: s chybami se těžko pracuje, funkce zkontroluj by měli spíš vracet string nebo objekt s detaily o chybě nebo nic pokud nedojde k chybě
/**
 * Třída aktivity
 */
class Aktivita
{

    use PrednacitaniTrait;

    private static array $objekty            = [];
    private static array $prihlaseniRawCache = [];
    /** @var array<string, array> */
    private static       $prihlaseniRawArrayCache = [];
    private static array $seznamUcastnikuCache    = [];
    /** @var array<int, true> ročníky, jejichž účastníci už v $seznamUcastnikuCache jsou */
    private static array $seznamUcastnikuNacteneRoky = [];

    private array $a; // databázový řádek s aktivitou
    private array $kolekce = []; // nadřízená kolekce, v rámci které byla aktivita načtena
    /** @var array<Lokace>|null */
    private ?array             $seznamLokaci;
    private                    $stav;
    private ?int               $idHlavniAktivityCache = null;
    private bool               $nova;           // jestli jde o nově uloženou aktivitu nebo načtenou z DB
    private bool               $prednacitat;    // zda bychom měli načíst data i pro další aktivity
    private SystemoveNastaveni $systemoveNastaveni;
    /** @var array<Uzivatel>|null */
    private array | null $organizatori;
    private              $uzavrenaOd;
    private              $typ;
    /** @var array<array<Uzivatel>> */
    private ?array $seznamUcastniku = null;
    private ?array $organizatoriIds = null;
    /** @var array<Tag>|null */
    private ?array            $tagy       = null;
    private ?AktivitaPrezence $prezence   = null;
    private ?Filesystem       $filesystem = null;
    private ?AktivitaTurnaj   $turnaj     = null;

    const AJAX_KLIC             = 'aEditFormTest'; // název post proměnné; ve které jdou data; pokud chceme ajaxově testovat jejich platnost a čekáme json odpověď
    const AJAX_CENA_KLIC        = 'aEditFormCena'; // název post proměnné; pokud se chceme ajaxově zeptat na cenu brigádnické aktivity a čekáme json odpověď
    const OBRAZEK_KLIC          = 'aEditObrazek';    // název proměnné; v které bude případně obrázek
    const ODMENA_ZA_HODINU_KLIC = 'odmena_za_hodinu';
    const TAGY_KLIC             = 'aEditTag'; // název proměnné; v které jdou tagy
    const LOKACE_KLIC           = 'aEditLokace'; // název proměnné; v které jdou lokace
    const HLAVNI_LOKACE_KLIC    = 'aEditHlavniLokace'; // název proměnné; v které jdou lokace
    const POTVRDIT_ZMENU_UDAJU_S_PRIHLASENYMI_KLIC = 'potvrditZmenuUdajuSPrihlasenymi';
    const POST_KLIC             = 'aEditForm'; // název proměnné (ve výsledku pole); v které bude editační formulář aktivity předávat data
    const PN_PLUSMINUSP         = 'cAktivitaPlusminusp'; // název post proměnné pro úpravy typu plus
    const PN_PLUSMINUSM         = 'cAktivitaPlusminusm'; // název post proměnné pro úpravy typu mínus
    const LIMIT_POPIS_KRATKY    = 180; // max počet znaků v krátkém popisku

    // kontakt na šéfa sekce u linie bez vyplněné hlavičky (KontaktSefaLinie), stejný jako na stránce linie
    public const KONTAKT_NA_SEFA_PROGRAMU = 'info@gamecon.cz';

    // jak se šéf sekce dozvěděl o mladším účastníkovi (akce_mladsi_ucastnik_sef_informovan.jak)
    private const string SEF_SEKCE_INFORMOVAN_EMAILEM = 'email';
    private const string SEF_SEKCE_INFORMOVAN_PRIHLASIL_JINY = 'prihlasil_jiny';

    // todo: tym asi lepší commenty k parametrům by bodly :)
    /* ignore a parametry kolem přihlašovátka */
    /** plus/mínus zkratky pro měnění míst v team. aktivitě */
    const PLUSMINUS                           = 0b00000000_00000001;
    /** plus/mínus zkratky pro každého */
    const PLUSMINUS_KAZDY                     = 0b00000000_00000010;
    /** ignorování stavu */
    const STAV                                = 0b00000000_00000100;
    /** odhlášení bez pokut */
    const BEZ_POKUT                           = 0b00000000_00010000;
    /** možnost zpětně měnit přihlášení */
    const ZPETNE                              = 0b00000000_00100000;
    /** přihlašovat i skryté technické a brigádnické aktivity */
    const INTERNI                             = 0b00000000_01000000;
    /** odhlášení bez mailů sledujícím */
    const NEPOSILAT_MAILY_SLEDUJICIM          = 0b00000000_10000000;
    /** možnost přihlásit před otevřením registrací na aktivity */
    const DOPREDNE                            = 0b00000001_00000000;
    const IGNOROVAT_LIMIT                     = 0b00000010_00000000;
    const IGNOROVAT_PRIHLASENI_NA_STEJNE_KOLO = 0b00000100_00000000;
    /** přihlašování na neaktivované, pro běžné přihlašování dosud neotevřené aktivity */
    const NEOTEVRENE                          = 0b00001000_00000000;
    const UKAZAT_DETAILY_CHYBY                = 0b00010000_00000000;
    /** nepřihlašuje ostaní kola turnaje */
    const IGNOROVAT_TURNAJ                    = 0b00100000_00000000;
    /** ignoruje kontroly přihlašování, nejčastěji protože už předtím proběhly, tak netřeba je pouštět znovu */
    const IGNOROVAT_KONTROLY                  = 0b01000000_00000000;
    const ODEMKNI_TYM_ODHLASENIM              = 0b10000000_00000000;
    const IGNOROVAT_ZAMCENI_TYMU            = 0b1_00000000_00000000;

    /* parametry kolem továrních metod */
    /** jen volné aktivity */
    const JEN_VOLNE  = 0b00000001;
    /** jen veřejně viditelné aktivity */
    const VEREJNE    = 0b00000010;
    const ZAMCENE    = 0b00000100;
    const NEUZAVRENE = 0b00001000;

    public static function dejPrazdnou(): self
    {
        return new static([], true);
    }

    /**
     * @param Aktivita[] $aktivity
     * @return ZmenaStavuAktivity|null
     */
    public static function posledniZmenaStavuAktivit(array $aktivity): ?ZmenaStavuAktivity
    {
        if (count($aktivity) === 0) {
            return null;
        }
        $posledniZnameStavyAktivit = [];
        foreach ($aktivity as $aktivita) {
            $posledniZnameStavyAktivit[$aktivita->id()] = ['idPoslednihoLogu' => 0];
        }

        return static::dejPosledniZmenyStavuAktivit($posledniZnameStavyAktivit)->posledniZmenaStavuAktivity();
    }

    public static function dejPosledniZmenyStavuAktivit(array $posledniZnameStavyAktivit): PosledniZmenyStavuAktivit
    {
        $posledniZmenyStavuAktivit = new PosledniZmenyStavuAktivit();
        foreach (self::dejDataPoslednichZmen($posledniZnameStavyAktivit) as $zmena) {
            $zmenaStavuAktivity = ZmenaStavuAktivity::vytvorZDatDatabaze(
                (int)$zmena['id_akce'],
                (int)$zmena['akce_stavy_log_id'],
                new \DateTimeImmutable($zmena['kdy']),
                (int)$zmena['id_stav'],
            );
            $posledniZmenyStavuAktivit->addPosledniZmenaStavuAktivity($zmenaStavuAktivity);
        }

        return $posledniZmenyStavuAktivit;
    }

    /**
     * @param string[][] $posledniZnameStavyAktivit Například {"4387":[{"idPoslednihoLogu": 12345}]}
     * Formát viz online-prezence-posledni-zname-zmeny-prihlaseni.js
     * @return array
     * @throws \DbException
     */
    private static function dejDataPoslednichZmen(array $posledniZnameStavyAktivit): array
    {
        if (!$posledniZnameStavyAktivit) {
            return [];
        }

        $whereOrArray = [];
        $sqlQueryParametry = [];
        foreach ($posledniZnameStavyAktivit as $idAktivity => ['idPoslednihoLogu' => $idPoslednihoZnamehoLogu]) {
            $idAktivity = (int)$idAktivity;
            $idPoslednihoZnamehoLogu = (int)$idPoslednihoZnamehoLogu;
            $whereOrArray[] = "(id_akce = $idAktivity AND akce_stavy_log_id > $idPoslednihoZnamehoLogu)";
        }
        $where = implode(' OR ', $whereOrArray);

        return dbFetchAll(<<<SQL
SELECT akce_stavy_log.id_akce,
       akce_stavy_log.id_stav,
       akce_stavy_log.kdy,
       akce_stavy_log.akce_stavy_log_id
FROM (
    SELECT akce_stavy_log.id_akce, MAX(akce_stavy_log.akce_stavy_log_id) AS id_posledniho_logu
    FROM akce_stavy_log
    WHERE {$where}
    GROUP BY id_akce
) AS nejnovejsi
INNER JOIN akce_stavy_log
    ON nejnovejsi.id_akce = akce_stavy_log.id_akce
        AND nejnovejsi.id_posledniho_logu = akce_stavy_log.akce_stavy_log_id
GROUP BY akce_stavy_log.id_akce
SQL
            , $sqlQueryParametry,
        );
    }

    /**
     * Vytvoří aktivitu dle výstupu z databáze. Pokud výstup (např. položkou
     * "přihlášen") je vztažen vůči uživateli, je potřeba ho zadat teď jako $u,
     * později to nebude možné.
     * @param array $dbRow
     * @throws \Exception
     */
    private function __construct(
        array              $dbRow,
        bool               $povolitPrazdnou = false,
        SystemoveNastaveni $systemoveNastaveni = null,
        bool               $prednacitat = false,
    ) {
        if (!$dbRow && !$povolitPrazdnou) {
            throw new \RuntimeException('Nelze vytvořiit aktivitu. Prázdný parametr jejího konstruktoru.');
        }
        $this->a = $dbRow;
        $this->nova = false;
        $this->prednacitat = $prednacitat;
        $this->systemoveNastaveni = $systemoveNastaveni ?? SystemoveNastaveni::zGlobals();

        $this->typ = $dbRow[Sql::TYP] ?? null;
        $this->stav = $dbRow[Sql::STAV] ?? null;
    }

    public function posledniZmenaStavuAktivity(): ?ZmenaStavuAktivity
    {
        return static::dejPosledniZmenyStavuAktivit([$this->id() => ['idPoslednihoLogu' => 0]])->posledniZmenaStavuAktivity();
    }

    /**
     * Aktivuje (zpřístupní pro přihlašování) aktivitu
     */
    public function aktivuj()
    {
        if (!$this->zacatek()) {
            throw new \Chyba('Aktivita nemá nastavený čas');
        }
        $this->zmenStav(StavAktivity::AKTIVOVANA);
        $this->refresh();
    }

    /**
     * POZOR: toto by se mělo dít jen výjimečně a měl by na to mít právo jen někdo.
     * Vrátí aktivovanou (přihlašovatelnou) aktivitu zpět na publikovanou (veřejnou, ale nepřihlašovatelnou)
     */
    public function deaktivuj()
    {
        if ($this->stav()->jeAktivovana()) {
            $this->priprav();
        }
        $this->refresh();
    }

    /**
     * POZOR: toto by se mělo dít jen výjimečně a měl by na to mít právo jen někdo.
     * Vrátí publikovanou (veřejnou, ale nepřihlašovatelnou) aktivitu zpět na novou (skrytou)
     */
    public function odpublikuj()
    {
        if ($this->stav()->jePublikovana()) {
            $this->zmenStav(StavAktivity::NOVA);
        }
        $this->refresh();
    }

    /**
     * Jestli je na aktivitu zakázáno uplatnit jakékoli procentuální slevy
     */
    public function bezSlevy(): bool
    {
        return (bool)$this->a[Sql::BEZ_SLEVY];
    }

    public function probehlaKorekce(): bool
    {
        return (bool)$this->a[Sql::PROBEHLA_KOREKCE];
    }

    public function nastavKorekci(bool $stav): void
    {
        dbQuery(<<<SQL
            UPDATE akce_seznam
            SET probehla_korekce = $0
            WHERE id_akce = {$this->id()}
            OR (patri_pod IS NOT NULL
                AND patri_pod = (SELECT a.patri_pod
                    FROM akce_seznam a
                    WHERE a.id_akce = {$this->id()}
                )
            )
            SQL,
            [$stav]);
        $this->a[Sql::PROBEHLA_KOREKCE] = $stav;
    }

    public function soucinitelCenyAktivity(
        \Uzivatel             $u,
    ): float {
        return (!$this->a[Sql::BEZ_SLEVY] && $u && $u->gcPrihlasen())
            ? $u->finance()->soucinitelCenyAktivit()
            : 1.;
    }

    /**
     * Cena aktivity čitelná člověkem, poplatná aktuálnímu okamžiku. V případě
     * uvedení uživatele vrací pro něj specifickou cenu.
     */
    public function cenaTextem(Uzivatel $u = null): ?string
    {
        if (TypAktivity::jeInterniDleId((int)$this->a[Sql::TYP])) {
            return null;
        }
        if ($this->cenaZaklad() <= 0) {
            return 'zdarma';
        }
        if ($this->a[Sql::BEZ_SLEVY]) {
            return round($this->cenaZaklad()) . '&thinsp;Kč';
        }
        if ($u && $u->gcPrihlasen()) {
            return round($this->cenaZaklad() * $u->finance()->soucinitelCenyAktivit()) . '&thinsp;Kč';
        }

        return round($this->cenaZaklad()) . '&thinsp;Kč';
    }

    /** Základní cena aktivity */
    public function cenaZaklad(): float
    {
        return (float)$this->a[Sql::CENA];
    }

    /**
     * @return array Vrací pole dalších kol této aktivity. Každé další kolo je
     *  samo polem, v kterém jsou jednotlivé aktivity (varianty) z kterých se dá
     *  v daném kole vybírat.
     */
    public function dalsiKola()
    {
        $dalsiKola = [];
        $dalsiKolo = [$this];
        while ($dalsiKolo = current($dalsiKolo)->deti()) {
            $dalsiKola[] = $dalsiKolo;
        }

        return $dalsiKola;
    }

    /**
     * Délka aktivity v hodinách, u aktivit po čtvrthodinách i necelá (1.25).
     * Bonus za vedení i přepočet na standardní aktivitu ji berou jako horní mez pásma,
     * takže necelá hodina padne do vyššího pásma (1:15 jako dvouhodinová).
     */
    public function delka(): float
    {
        if (($zacatek = $this->zacatek()) && ($konec = $this->konec())) {
            return fmod(($konec->getTimestamp() - $zacatek->getTimestamp()) / 3600 + 24, 24);
        }

        return 0.0;
    }

    /** Délka aktivity pro zobrazení - tvar 2 h, 1 h 15 min nebo 45 min */
    public function delkaTextem(): string
    {
        $minut = (int)round($this->delka() * 60);
        $casti = [];
        if (intdiv($minut, 60) > 0 || $minut === 0) {
            $casti[] = intdiv($minut, 60) . "\u{2009}h";
        }
        if ($minut % 60 > 0) {
            $casti[] = ($minut % 60) . "\u{2009}min";
        }

        return implode(' ', $casti);
    }

    public function rok(): int
    {
        return (int)$this->a['rok'];
    }

    /**
     * @return string datum ve stylu Pátek 14-18 nebo Pátek 14:15-18 (skutečný čas)
     */
    public function denCasSkutecny(): string
    {
        if ($this->denSkutecny() && $this->konec()) {
            return $this->denSkutecny()->format('l') . ' ' . $this->denSkutecny()->formatHodinaPripadneSMinutami()
                . '–' . $this->konec()->formatHodinaPripadneSMinutami();
        }

        return '';
    }

    /**
     * Den a čas aktivity pro čtenáře v daném jazyce: česky jako {@see denCasSkutecny()} („pátek 19:30–21“),
     * anglicky „Friday 19:30–21:00“. Prázdné, když aktivita nemá čas.
     */
    public function getDenCasSkutecnyVJazyce(Jazyk $jazyk): string
    {
        if ($jazyk === Jazyk::CESTINA) {
            return $this->denCasSkutecny();
        }
        $zacatek = $this->denSkutecny();
        $konec   = $this->konec();
        if ($zacatek === null || $konec === null) {
            return '';
        }

        return Preklad::t('aktivity.termin', ['zacatek' => $zacatek, 'konec' => $konec], $jazyk);
    }

    /**
     * Skutečný den - nepřesouvá se do předchozího dne pokud je po půlnoci
     */
    public function denSkutecny(): DateTimeCz | null
    {
        return self::denAktivity($this, false);
    }

    /**
     * Oficiální den, do kterého aktivita spadá (může být po půlnoci, ale spadá do předchozího dne)
     */
    public function denProgramu(): DateTimeCz | null
    {
        return self::denAktivity($this, true);
    }

    private static function denAktivity(
        ?Aktivita $aktivita,
        bool      $programovy,
    ): DateTimeCz | null {
        if ($aktivita && $aktivita->zacatek()) {
            return (!$programovy || ($aktivita->zacatek()->format('H') >= PROGRAM_ZACATEK))
                ? $aktivita->zacatek()
                : (clone $aktivita->zacatek())->minusDen();
        }

        return null;
    }

    public function idTurnaje(): ?int
    {
        return isset($this->a[Sql::ID_TURNAJE]) && $this->a[Sql::ID_TURNAJE] !== null
            ? (int)$this->a[Sql::ID_TURNAJE]
            : null;
    }

    public function turnajKolo(): ?int
    {
        return isset($this->a[Sql::TURNAJ_KOLO]) && $this->a[Sql::TURNAJ_KOLO] !== null
            ? (int)$this->a[Sql::TURNAJ_KOLO]
            : null;
    }

    public function jeSoucastiTurnaje(): bool
    {
        return $this->idTurnaje() !== null;
    }

    /**
     * Vrátí AktivitaTurnaj objekt, pokud je aktivita součástí turnaje, jinak null.
     * Lazy-loads turnaj na první požadavek.
     */
    public function turnaj(): ?AktivitaTurnaj
    {
        if (!$this->jeSoucastiTurnaje()) {
            return null;
        }

        if ($this->turnaj === null) {
            $this->turnaj = AktivitaTurnaj::najdiPodleId($this->idTurnaje());
        }

        return $this->turnaj;
    }

    public function jeToDalsiKolo(): bool
    {
        return $this->jeSoucastiTurnaje() && $this->turnajKolo() !== 1;
    }

    /** Počet hodin do začátku aktivity (float) */
    public function zbyvaHodinDoZacatku(): float
    {
        $zacatek = $this->zacatek();
        if (!$zacatek) {
            return (float)PHP_INT_MAX;
        }

        return ($zacatek->getTimestamp() - $this->systemoveNastaveni->ted()->getTimestamp()) / 3600;
    }

    /**
     * Vrátí HTML kód editoru aktivit určený pro vytváření a editaci aktivity.
     * Podle nastavení $a buď aktivitu edituje nebo vytváří.
     * @todo Zkusit refaktorovat editor na samostatnou třídu, pokud to půjde bez
     * vytvoření závislostí na vnitřní proměnné aktivity.
     */
    public static function editor(
        SystemoveNastaveni $systemoveNastaveni,
        ?Aktivita          $a = null,
    ) {
        return self::vytvorEditorAktivity(
            editorTagu: new EditorTagu(),
            aktivita: $a,
            systemoveNastaveni: $systemoveNastaveni,
        );
    }

    /**
     * Vrátí pole obsahující chyby znemožňující úpravu aktivity. Hodnoty jsou
     * chybové hlášky. Význam indexů ndef (todo možno rozšířit).
     * @param array $a Pole odpovídající strukturou vkládanému (upravovanému) řádku DB,
     * podle toho nemá (má) id aktivity
     */
    protected static function editorChyby(array $a)
    {
        $chyby = [];
        $puvodniAktivita = !empty($a[Sql::ID_AKCE])
            ? self::zId((int)$a[Sql::ID_AKCE])
            : null;
        // kontrola dostupnosti organizátorů v daný čas
        if ($casy = self::dejCasyZFormulare($a, $puvodniAktivita)) {
            [$zacatek, $konec] = $casy;
            if ($zacatek >= $konec) {
                $chyby[] = 'Konec aktivity musí být po jejím začátku.';
            }
            if (!self::jeCasZFormulareNaKrokuNeboPuvodni($a[Sql::ZACATEK], $puvodniAktivita?->zacatek())
                || !self::jeCasZFormulareNaKrokuNeboPuvodni($a[Sql::KONEC], $puvodniAktivita?->konec())
            ) {
                $chyby[] = 'Začátek i konec aktivity musí být po čtvrthodinách.';
            }
            foreach ($a['organizatori'] ?? [] as $orgId) {
                $org = Uzivatel::zId($orgId);
                if ($kolizniAktivita = $org->maKoliziSJinouAktivitouVCase($zacatek, $konec, $puvodniAktivita)) {
                    $chyby[] = 'Organizátor ' . $org->jmenoNick() . ' má v danou dobu jinou aktivitu: ' . $kolizniAktivita->nazev();
                }
            }
        }

        if (mb_strlen($a[Sql::POPIS_KRATKY] ?? '') > self::LIMIT_POPIS_KRATKY) {
            $chyby[] = sprintf('Krátký popis překračuje maximální povolenou délku %d znaků.', self::LIMIT_POPIS_KRATKY);
        }

        $chybaTypu = self::zkontrolujTyp($a, $puvodniAktivita);
        if ($chybaTypu !== null) {
            $chyby[] = $chybaTypu;
        }

        // kontrola duplicit url
        if (self::urlJeObsazena($a)) {
            $chyby[] = sprintf(
                "Url '%s' je už letos použitá pro jinou aktivitu. Vyberte jinou, nebo použijte tlačítko „inst“ v seznamu aktivit pro duplikaci.",
                $a[Sql::URL_AKCE],
            );
        }

        return $chyby;
    }

    /**
     * Nově vybraný typ musí být aktivní. Neaktivní typ, například „(bez typu – organizační)“ starých aktivit,
     * si aktivita, která ho má, může jen ponechat.
     *
     * @param array<string, mixed> $a data z formuláře editoru
     * @return string|null chyba, null když je typ v pořádku
     */
    private static function zkontrolujTyp(array $a, ?Aktivita $puvodniAktivita): ?string
    {
        $typ = $a[Sql::TYP] ?? null;
        if ($typ === null) {
            // nevybraný typ prohlížeč neodešle (volba je disabled); bez typu by DB uložila 0
            return $puvodniAktivita === null
                ? 'Vyber typ aktivity.'
                : null; // existující aktivita si typ ponechá
        }
        // jen celé číslo: uloží se hodnota z formuláře a DB by například „4.6“ zaokrouhlila na jiný typ, než prošel kontrolou
        $idTypu = is_int($typ) || is_string($typ)
            ? filter_var($typ, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : false;
        if ($idTypu === false) {
            return 'Vyber typ aktivity.';
        }
        if ($puvodniAktivita !== null && $idTypu === (int)$puvodniAktivita->a[Sql::TYP]) {
            return null;
        }
        $typAktivity = TypAktivity::zId($idTypu);
        if ($typAktivity === null) {
            return 'Vyber typ aktivity.';
        }
        if (!$typAktivity->isAktivni()) {
            return sprintf('Typ aktivity „%s“ se už nepoužívá, vyber jiný.', $typAktivity->nazevJednotnehoCisla());
        }

        return null;
    }

    protected static function urlJeObsazena(array $a): bool
    {
        return (bool)dbOneLine('SELECT 1 FROM akce_seznam
      WHERE url_akce = $0 AND ( patri_pod IS NULL OR patri_pod != $1 ) AND id_akce != $2 AND rok = $3',
            [0 => $a[Sql::URL_AKCE], 1 => $a[Sql::PATRI_POD], 2 => $a[Sql::ID_AKCE], 3 => ROCNIK],
        );
    }

    /**
     * Vrátí v chyby v JSON formátu (pro ajax) nebo FALSE pokud žádné nejsou
     */
    public static function editorChybyJson()
    {
        $a = $_POST[self::POST_KLIC];

        return json_encode(['chyby' => self::editorChyby($a)]);
    }

    /**
     * Vrátí html kód editoru, je možné parametrizovat, co se pomocí něj dá měnit
     */
    protected static function vytvorEditorAktivity(
        EditorTagu         $editorTagu,
        ?Aktivita          $aktivita,
        SystemoveNastaveni $systemoveNastaveni = null,
    ) {
        // inicializace šablony
        $xtpl = new XTemplate(__DIR__ . '/templates/editor-aktivity.xtpl');
        $xtpl->assign('fields', self::POST_KLIC); // název proměnné (pole) v kterém se mají posílat věci z formuláře
        $xtpl->assign('ajaxKlic', self::AJAX_KLIC);
        $xtpl->assign('ajaxCenaKlic', self::AJAX_CENA_KLIC);
        $xtpl->assign('obrKlic', self::OBRAZEK_KLIC);
        $xtpl->assign('obrKlicUrl', self::OBRAZEK_KLIC . 'Url');
        $xtpl->assign('aEditLokace', self::LOKACE_KLIC);
        $xtpl->assign('aEditHlavniLokace', self::HLAVNI_LOKACE_KLIC);
        $xtpl->assign('aEditTag', self::TAGY_KLIC);
        $xtpl->assign('potvrditZmenuUdajuSPrihlasenymiKlic', self::POTVRDIT_ZMENU_UDAJU_S_PRIHLASENYMI_KLIC);
        $xtpl->assign('limitPopisKratky', self::LIMIT_POPIS_KRATKY);
        $xtpl->assign('typBrigadnicka', TypAktivity::BRIGADNICKA);
        $xtpl->assign('zacatekProgramuMinut', PROGRAM_ZACATEK * 60);
        $xtpl->assign('sledovanaPoleConfig', json_encode(ZmenyAktivitySPrihlasenymi::SLEDOVANA_POLE, JSON_UNESCAPED_UNICODE));
        $xtpl->assign('poleNaRodinuConfig', json_encode(ZmenyAktivitySPrihlasenymi::POLE_PROPAGOVANA_NA_RODINU, JSON_UNESCAPED_UNICODE));

        if ($aktivita) {
            $aktivitaData = $aktivita->a; // databázový řádek
            $xtpl->assign($aktivitaData);
            $xtpl->assign(Sql::POPIS, $aktivitaData[Sql::POPIS]);
            $xtpl->assign('urlObrazku', $aktivita->obrazek());
            $xtpl->assign(Sql::VYBAVENI, $aktivita->vybaveni());
        }
        $xtpl->assign('pocetPrihlasenych', $aktivita?->pocetPrihlasenych() ?? 0);
        $xtpl->assign('pocetPrihlasenychVcetneInstanci', $aktivita?->pocetPrihlasenychVcetneInstanci() ?? 0);

        self::parseUpravyTabulkaTagy($aktivita, $editorTagu, $xtpl);
        self::parseUpravyTabulkaLokace($aktivita, $xtpl);
        self::parseUpravyTabulkaTurnaje($aktivita, $xtpl);

        // editace dnů + časů
        // načtení dnů
        self::parseUpravyTabulkaDen($aktivita, $xtpl); // načtení časů
        self::parseUpravyTabulkaZacatekAKonec($aktivita, $xtpl);

        // načtení organizátorů
        self::parseUpravyTabulkaVypraveci($aktivita, $xtpl);

        // načtení typů
        self::parseUpravyTabulkaTypy($aktivita, $xtpl);
        self::parseUpravyTabulkaJazyk($aktivita, $xtpl);

        // výstup
        $xtpl->parse('upravy.tabulka');

        if (Uzivatel::zSession()->maPravo(Pravo::PROVADI_KOREKCE)) {
            $xtpl->parse('upravy.checkboxKorekce');
        }
        $xtpl->parse('upravy');

        return $xtpl->text('upravy');
    }

    private static function parseUpravyTabulkaLokace(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ): void {
        $vsechnyLokace = Lokace::zVsech();
        usort($vsechnyLokace, [Lokace::class, 'porovnejPodlePoradi']);

        /** @var array<string, array<int, Lokace>> $vsechnyLokacePodlePoznamky */
        $vsechnyLokacePodlePoznamky = [];
        foreach ($vsechnyLokace as $lokace) {
            $vsechnyLokacePodlePoznamky[trim((string)$lokace->poznamka())][] = $lokace;
        }

        $encodeForHtml = static function (
            ?string $value,
        ): string {
            return htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5);
        };

        $idckaVybranychLokaci = $aktivita?->seznamLokaciIdcka() ?? [];

        // místnosti se stejnou poznámkou jsou v jedné skupině (jeden nadpis), místnosti bez poznámky mimo skupinu
        foreach ($vsechnyLokacePodlePoznamky as $poznamka => $lokaceSeStejnouPoznamkou) {
            $poznamka = (string)$poznamka; // číselný klíč pole by byl int
            $jeSkupina = $poznamka !== '';
            $indexPosledniLokace = count($lokaceSeStejnouPoznamkou) - 1;
            foreach ($lokaceSeStejnouPoznamkou as $indexLokace => $lokace) {
                $xtpl->assign('id_lokace', $lokace->id());
                $xtpl->assign('nazev_lokace', $encodeForHtml($lokace->nazev()));
                $xtpl->assign('lokace_selected', in_array($lokace->id(), $idckaVybranychLokaci, true)
                    ? 'selected'
                    : '');
                $xtpl->assign(
                    'optgroup_lokace_start',
                    $jeSkupina && $indexLokace === 0
                        ? '<optgroup label="' . $encodeForHtml(mb_ucfirst($poznamka)) . '">'
                        : '',
                );
                $xtpl->assign(
                    'optgroup_lokace_end',
                    $jeSkupina && $indexLokace === $indexPosledniLokace
                        ? '</optgroup>'
                        : '',
                );
                $xtpl->parse('upravy.tabulka.lokace');
            }
        }

        // Nabídku hlavní místnosti (automaticky + vybrané místnosti) skládá jen JS v šabloně, při načtení i při každé
        // změně místností. Odsud dostane všechny místnosti v pořadí a výslovně zvolenou hlavní místnost, pokud nějaká je.
        $idZvoleneHlavniLokace = $aktivita?->getIdZvoleneHlavniLokace();
        $xtpl->assign(
            'idZvoleneHlavniLokace',
            $idZvoleneHlavniLokace !== null && in_array($idZvoleneHlavniLokace, $idckaVybranychLokaci, true)
                ? $idZvoleneHlavniLokace
                : '',
        );
        $xtpl->assign(
            'lokaceProHlavniLokaciJson',
            json_encode(
                array_map(
                    static fn(
                        Lokace $lokace,
                    ): array => ['id' => $lokace->id(), 'nazev' => (string)$lokace->nazev()],
                    $vsechnyLokace,
                ),
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR,
            ),
        );
    }

    private static function dejRozsirenyNazevAktivity(Aktivita $aktivita): string
    {
        return sprintf(
            '%d - %s - %s %s-%s',
            $aktivita->id(),
            $aktivita->nazev(),
            $aktivita->zacatek()
                ? $aktivita->zacatek()->format('l')
                : '',
            $aktivita->zacatek()
                ? $aktivita->zacatek()->formatHodinaPripadneSMinutami()
                : '',
            $aktivita->konec()
                ? $aktivita->konec()->formatHodinaPripadneSMinutami()
                : '',
        );
    }

    private static function parseUpravyTabulkaTurnaje(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ): void {
        $aktualniTurnajId = $aktivita
            ? dbOneCol(
                'SELECT id_turnaje FROM akce_seznam WHERE id_akce = $0',
                [0 => $aktivita->id()],
            )
            : null;
        $aktualniKolo = $aktivita
            ? (int)dbOneCol(
                'SELECT turnaj_kolo FROM akce_seznam WHERE id_akce = $0',
                [0 => $aktivita->id()],
            )
            : 0;
        for ($kolo = 1; $kolo <= 5; $kolo++) {
            $xtpl->assign('turnaj_kolo_' . $kolo, $kolo === $aktualniKolo ? 'selected' : '');
        }
        $turnaje = dbFetchAll(
            'SELECT id_turnaje, nazev FROM turnaje WHERE rok = $0 ORDER BY nazev',
            [0 => ROCNIK],
        );
        foreach ($turnaje as $turnaj) {
            $xtpl->assign('id_turnaje', $turnaj['id_turnaje']);
            $xtpl->assign('nazev_turnaje', htmlspecialchars($turnaj['nazev'], ENT_QUOTES | ENT_HTML5));
            $xtpl->assign('turnaj_selected', (int)$turnaj['id_turnaje'] === (int)$aktualniTurnajId ? 'selected' : '');
            $xtpl->parse('upravy.tabulka.turnaj');
        }
        if ($aktualniTurnajId) {
            $kolaInfo = dbFetchAll(
                'SELECT turnaj_kolo, zacatek, konec, id_akce, team_kapacita, stav
                 FROM akce_seznam
                 WHERE id_turnaje = $0 AND turnaj_kolo > 0
                 ORDER BY turnaj_kolo, zacatek',
                [0 => $aktualniTurnajId],
            );
            $pocetAktivitVKole = [];
            foreach ($kolaInfo as $koloInfo) {
                $kolo = (int)$koloInfo['turnaj_kolo'];
                $pocetAktivitVKole[$kolo] = ($pocetAktivitVKole[$kolo] ?? 0) + 1;
            }
            $maViceAktivitVKole = !empty(array_filter($pocetAktivitVKole, static fn(int $pocet) => $pocet > 1));
            if ($maViceAktivitVKole && $aktivita && !$aktivita->tymova()) {
                $xtpl->parse('upravy.tabulka.kolaTurnaje.varovaniNetymovyVyber');
            }
            foreach ($kolaInfo as $koloInfo) {
                $zacatek = $koloInfo['zacatek'] ? new DateTimeCz($koloInfo['zacatek']) : null;
                $konec   = $koloInfo['konec'] ? new DateTimeCz($koloInfo['konec']) : null;
                $xtpl->assign([
                    'kolo_cislo'        => $koloInfo['turnaj_kolo'],
                    'kolo_den'          => $zacatek ? $zacatek->format('l') : '?',
                    'kolo_cas_od'       => $zacatek ? $zacatek->formatHodinaPripadneSMinutami() : '?',
                    'kolo_cas_do'       => $konec ? $konec->formatHodinaPripadneSMinutami() : '?',
                    'kolo_id_akce_html'  => (int)$koloInfo['id_akce'] === $aktivita?->id()
                        ? '<strong>' . $koloInfo['id_akce'] . '</strong>'
                        : '<a href="' . Urls::urlAdminDetailAktivity((int)$koloInfo['id_akce']) . '">' . $koloInfo['id_akce'] . '</a>',
                    'kolo_team_kapacita' => $koloInfo['team_kapacita'] ?? '',
                    'kolo_pripravena'    => (int)$koloInfo['stav'] !== StavAktivity::NOVA
                        ? '✓'
                        : '<input type="hidden" name="koloAktivitaId" value="' . (int)$koloInfo['id_akce'] . '">'
                            . '<button type="submit" name="publikovatKolo" value="1" class="publikovat" style="padding-left:0;padding-right:0" title="Publikuj na webu">pub</button>',
                ]);
                $xtpl->parse('upravy.tabulka.kolaTurnaje.koloTurnaje');
            }
            $xtpl->parse('upravy.tabulka.kolaTurnaje');
        }
    }

    private static function parseUpravyTabulkaDen(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ) {
        $denAktivity = self::denAktivity($aktivita, true);
        $xtpl->assign([
            'selected' => $aktivita && !$aktivita->zacatek()
                ? 'selected'
                : '',
            'den'      => 0,
            'denSlovy' => '?',
        ]);
        $xtpl->parse('upravy.tabulka.den');
        for ($den = new DateTimeCz(PROGRAM_OD); $den->pred(PROGRAM_DO); $den->plusDen()) {
            $xtpl->assign([
                'selected' => $aktivita && $den->stejnyDen($denAktivity)
                    ? 'selected'
                    : '',
                'den'      => $den->format('Y-m-d'),
                'denSlovy' => $den->format('l'),
            ]);
            $xtpl->parse('upravy.tabulka.den');
        }
    }

    private static function parseUpravyTabulkaZacatekAKonec(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ) {
        $krok = Program::KROK_CASU_AKTIVITY_MINUT;
        $aZacatek = $aktivita && $aktivita->zacatek()
            ? Program::minutaDne($aktivita->zacatek())
            : null;
        $aKonec = $aktivita && $aktivita->konec()
            ? Program::minutaDne($aktivita->konec())
            : null;
        $casyZacatku = Program::seznamCasuZacatku();
        $casyKonce = array_map(static fn(int $casZacatku): int => $casZacatku + $krok, $casyZacatku);

        foreach ([null, ...self::dejCasySCasemAktivity($casyZacatku, $aZacatek)] as $casZacatku) {
            $xtpl->assign('selected', $aZacatek === $casZacatku
                ? 'selected'
                : '');
            $xtpl->assign(Sql::ZACATEK, $casZacatku !== null
                ? Program::formatujCasFormulare($casZacatku)
                : '');
            $xtpl->assign('zacatekSlovy', $casZacatku !== null
                ? Program::formatujCasFormulare($casZacatku)
                : '?');
            $xtpl->parse('upravy.tabulka.zacatek');
        }

        foreach ([null, ...self::dejCasySCasemAktivity($casyKonce, $aKonec)] as $casKonce) {
            // konec o půlnoci je v nabídce 24:00, u aktivity minuta 0
            $xtpl->assign('selected', $casKonce !== null && $aKonec === $casKonce % (24 * 60)
                ? 'selected'
                : '');
            $xtpl->assign(Sql::KONEC, $casKonce !== null
                ? Program::formatujCasFormulare($casKonce)
                : '');
            $xtpl->assign('konecSlovy', $casKonce !== null
                ? Program::formatujCasFormulare($casKonce)
                : '?');
            $xtpl->parse('upravy.tabulka.konec');
        }
    }

    /**
     * Nabídka časů doplněná o čas, který aktivita už má a v nabídce chybí (starší čas mimo
     * čtvrthodiny nebo mimo hodiny programu). Bez něj by editor předvybral jiný čas a uložení
     * beze změny by aktivitu posunulo, u aktivity s přihlášenými bez varování.
     *
     * @param array<int> $casy minuty od půlnoci v pořadí nabídky
     * @return array<int>
     */
    private static function dejCasySCasemAktivity(array $casy, ?int $minutaAktivity): array
    {
        $minutyDne = array_map(static fn(int $cas): int => $cas % (24 * 60), $casy);
        if ($minutaAktivity === null || in_array($minutaAktivity, $minutyDne, true)) {
            return $casy;
        }
        $krok = Program::KROK_CASU_AKTIVITY_MINUT;
        $predchoziVNabidce = array_search(intdiv($minutaAktivity, $krok) * $krok, $minutyDne, true);
        if ($predchoziVNabidce === false) {
            return [...$casy, $minutaAktivity];
        }
        array_splice($casy, $predchoziVNabidce + 1, 0, [$minutaAktivity]);

        return $casy;
    }

    private static function parseUpravyTabulkaVypraveci(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ): void {
        $q = dbQuery(<<<SQL
                SELECT u.id_uzivatele, u.login_uzivatele, u.jmeno_uzivatele, u.prijmeni_uzivatele
                FROM uzivatele_hodnoty u
                JOIN platne_role_uzivatelu
                    ON u.id_uzivatele = platne_role_uzivatelu.id_uzivatele
                JOIN prava_role
                    ON platne_role_uzivatelu.id_role = prava_role.id_role
                WHERE prava_role.id_prava = $0
                GROUP BY u.login_uzivatele
                ORDER BY u.login_uzivatele
            SQL,
            [
                0 => Pravo::PORADANI_AKTIVIT,
            ],
        );

        $vsichniOrg = [];
        while ($uzivatelData = mysqli_fetch_assoc($q)) {
            $vsichniOrg[$uzivatelData['id_uzivatele']] = Uzivatel::jmenoNickZjisti($uzivatelData);
        }
        $aktOrg = $aktivita
            ? array_map(static function (
                Uzivatel $e,
            ) {
                return (int)$e->id();
            }, $aktivita->organizatori())
            : [];
        $aktOrg[] = 0; // poslední pole má selected 0 (žádný org)
        foreach ($vsichniOrg as $id => $org) {
            if (in_array($id, $aktOrg, false)) {
                $xtpl->assign('vypravecSelected', 'selected');
            } else {
                $xtpl->assign('vypravecSelected', '');
            }
            $xtpl->assign('vypravecId', $id);
            $xtpl->assign('vypravecJmeno', $org);
            $xtpl->parse('upravy.tabulka.vypraveci.vypravec');
        }
        // fotka a text vypravěče se ukazují na jeho stránce na webu, spravují se v Medailoncích
        $vypraveciAktivity = $aktivita?->organizatori() ?? [];
        foreach ($vypraveciAktivity as $vypravec) {
            $xtpl->assign([
                'medailonekIdVypravece' => $vypravec->id(),
                'medailonekJmeno'       => htmlspecialchars((string)$vypravec->jmenoNick()),
                'medailonekFotka'       => $vypravec->fotka()
                    ? '📷'
                    : '(bez fotky)',
            ]);
            $xtpl->parse('upravy.tabulka.vypraveci.medailonky.medailonek');
        }
        if ($vypraveciAktivity !== []) {
            $xtpl->parse('upravy.tabulka.vypraveci.medailonky');
        }
        $xtpl->parse('upravy.tabulka.vypraveci');
    }

    private static function parseUpravyTabulkaTypy(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ): void {
        $idTypuAktivity = $aktivita !== null
            ? (int)$aktivita->a[Sql::TYP]
            : null;
        // Neaktivní typy, například „(bez typu – organizační)“, se nenabízí. Typ, který aktivita už má, se nabídne
        // i neaktivní, jinak by ho uložení formuláře potichu změnilo, viz zkontrolujTyp().
        // Typy se záporným pořadím (technické, brigádnické a tak) jsou na konci.
        $typy = dbFetchAll(<<<'SQL'
            SELECT id_typu, typ_1p
            FROM akce_typy
            WHERE aktivni = 1 OR id_typu = $0
            ORDER BY poradi < 0, ABS(poradi)
            SQL, [0 => $idTypuAktivity]);
        if ($idTypuAktivity === null) {
            // nová aktivita nemá předvybraný typ, ať se nezadá omylem ten první
            $xtpl->parse('upravy.tabulka.vyberTypu');
        }
        foreach ($typy as $akceTypData) {
            $xtpl->assign('selected', (int)$akceTypData['id_typu'] === $idTypuAktivity
                ? 'selected'
                : '');
            $xtpl->assign($akceTypData);
            $xtpl->parse('upravy.tabulka.typ');
        }
    }

    private static function parseUpravyTabulkaJazyk(
        ?Aktivita $aktivita,
        XTemplate $xtpl,
    ): void {
        $jazykAktivity = $aktivita?->jazyk() ?? JazykAktivity::vychozi();
        foreach (JazykAktivity::cases() as $jazyk) {
            $xtpl->assign([
                'jazykKod'      => $jazyk->value,
                'jazykNazev'    => $jazyk->nazev(),
                'jazykSelected' => $jazyk === $jazykAktivity
                    ? 'selected'
                    : '',
            ]);
            $xtpl->parse('upravy.tabulka.jazyk');
        }
    }

    /**
     * @param array<string> $vybraneTagy
     */
    private static function parseUpravyTabulkaTagy(
        ?Aktivita  $aktivita,
        EditorTagu $editorTagu,
        XTemplate  $xtpl,
    ): void {
        $vybraneTagy = $aktivita?->tagy() ?? [];
        $vsechnyTagy = $editorTagu->getTagy();
        $pocetVsechTagu = count($vsechnyTagy);
        $nazevPredchoziKategorie = null;
        foreach ($vsechnyTagy as $indexTagu => $mappedTag) {
            $encodedTag = [];
            foreach ($mappedTag as $tagKey => $tagValue) {
                $encodedTag[$tagKey] = htmlspecialchars($tagValue, ENT_QUOTES | ENT_HTML5);
            }
            $jeNovaKategorie = $nazevPredchoziKategorie !== $mappedTag['nazev_kategorie'];
            $xtpl->assign('id_tagu', $encodedTag['id']);
            $xtpl->assign('nazev_tagu', $encodedTag['nazev']);
            $xtpl->assign('tag_selected', in_array($encodedTag['nazev'], $vybraneTagy, true)
                ? 'selected'
                : '');
            $xtpl->assign(
                'previous_optgroup_tag_end',
                $jeNovaKategorie && $nazevPredchoziKategorie !== null
                    ? '</optgroup>'
                    : '',
            );
            $xtpl->assign(
                'optgroup_tag_start',
                $jeNovaKategorie
                    ? '<optgroup label="' . mb_ucfirst($encodedTag['nazev_kategorie']) . '">'
                    : '',
            );
            $xtpl->assign(
                'last_optgroup_tag_end',
                $indexTagu + 1 === $pocetVsechTagu
                    ? '</optgroup>'
                    : '',
            );
            $xtpl->parse('upravy.tabulka.tag');
            $nazevPredchoziKategorie = $mappedTag['nazev_kategorie'];
        }
    }

    /**
     * Vrátí, jestli se volající stránka snaží získat JSON data pro ověření formu
     */
    public static function editorTestJson(): bool
    {
        return isset($_POST[self::AJAX_KLIC]);
    }

    public static function editorCenaTestJson(): bool
    {
        return isset($_POST[self::AJAX_CENA_KLIC]);
    }

    /**
     * Vrátí v JSON formátu (pro ajax) cenu, jakou by uložil formulář editoru, nebo null, když z něj nejde spočítat
     */
    public static function editorCenaJson(): string
    {
        $formular = (array)($_POST[self::POST_KLIC] ?? []);
        $casy = self::dejCasyZFormulare($formular);
        $cena = $casy === null
            ? null
            : self::vypocitejCenuBrigadnickeAktivity(
                [
                    Sql::TYP     => $formular[Sql::TYP] ?? null,
                    Sql::ZACATEK => $casy[0]->formatDb(),
                    Sql::KONEC   => $casy[1]->formatDb(),
                ],
                (int)post(self::ODMENA_ZA_HODINU_KLIC),
            );

        return json_encode(['cena' => $cena]);
    }

    /**
     * Když formulář posílá den i časy, které aktivita už má, vrátí se její uložené časy: u starší
     * aktivity mimo hodiny programu (např. 7:00–9:00 při začátku programu v 8:00) by pravidla
     * pro den po půlnoci daly začátek a konec do různých dnů a aktivita by nešla uložit beze změny.
     *
     * @return array{DateTimeCz, DateTimeCz}|null začátek a konec aktivity z dne a hodin ve formuláři, null, když některý chybí
     */
    private static function dejCasyZFormulare(array $formular, ?Aktivita $puvodniAktivita = null): ?array
    {
        if (empty($formular['den'])) {
            return null;
        }
        $puvodniZacatek = $puvodniAktivita?->zacatek();
        $puvodniKonec = $puvodniAktivita?->konec();
        if ($puvodniZacatek !== null
            && $puvodniKonec !== null
            && $puvodniAktivita->denProgramu()?->format(DateTimeCz::FORMAT_DATUM_DB) === (string)$formular['den']
            && self::jeStejnaMinutaDne($formular[Sql::ZACATEK] ?? null, $puvodniZacatek)
            && self::jeStejnaMinutaDne($formular[Sql::KONEC] ?? null, $puvodniKonec)
        ) {
            return [clone $puvodniZacatek, clone $puvodniKonec];
        }
        $denZacatku = Program::denAktivityDleZacatku($formular);
        $denKonce = Program::denAktivityDleKonce($formular);
        if ($denZacatku === null || $denKonce === null) {
            return null;
        }

        return [
            $denZacatku->add(new \DateInterval('PT' . Program::minutyZCasuFormulare($formular[Sql::ZACATEK]) . 'M')),
            $denKonce->add(new \DateInterval('PT' . Program::minutyZCasuFormulare($formular[Sql::KONEC]) . 'M')),
        ];
    }

    /**
     * Čas mimo čtvrthodiny projde jen tehdy, když ho aktivita už má (starší aktivita uložená beze změny času).
     */
    private static function jeCasZFormulareNaKrokuNeboPuvodni(mixed $casZFormulare, ?\DateTimeInterface $puvodniCas): bool
    {
        $minuty = Program::minutyZCasuFormulare($casZFormulare);
        if ($minuty === null) {
            return false;
        }

        return Program::jeNaKrokuCasuAktivity($minuty)
            || self::jeStejnaMinutaDne($casZFormulare, $puvodniCas);
    }

    private static function jeStejnaMinutaDne(mixed $casZFormulare, ?\DateTimeInterface $puvodniCas): bool
    {
        $minuty = Program::minutyZCasuFormulare($casZFormulare);

        return $minuty !== null
            && $puvodniCas !== null
            && Program::minutaDne($puvodniCas) === $minuty % (24 * 60);
    }

    /**
     * Zpracuje data odeslaná formulářem s vloženým editorem
     * vrací null pokud se nic nestalo nebo aktualizovaný objekt Aktivita,
     *   pokud k nějaké aktualizaci došlo.
     */
    public static function editorZpracuj(bool | null $maPravoNaProvadeniKorekci): ?Aktivita
    {
        if (!isset($_POST[self::POST_KLIC])) {
            return null;
        }

        // úprava přijatých dat
        $a = (array)$_POST[self::POST_KLIC];
        $dataZFormulare = $a;
        $puvodniAktivita = !empty($a[Sql::ID_AKCE])
            ? self::zId((int)$a[Sql::ID_AKCE])
            : null;
        $potvrzenaZmenaUdajuSPrihlasenymi = (bool)post(self::POTVRDIT_ZMENU_UDAJU_S_PRIHLASENYMI_KLIC);
        // v případě nezobrazení tabulky a tudíž chybějícího text. pole s url (viz šablona) se použije hidden pole s původní url
        if (empty($a[Sql::URL_AKCE]) && !empty($_POST[self::POST_KLIC . 'staraUrl'])) {
            $a[Sql::URL_AKCE] = $_POST[self::POST_KLIC . 'staraUrl'];
        }
        if (empty($a[Sql::URL_AKCE])) {
            $a[Sql::URL_AKCE] = RemoveDiacritics::toConstantLikeValue($a[Sql::NAZEV_AKCE]);
            $zakladUrl = $a[Sql::URL_AKCE];
            $poradiUrl = 1;
            while (self::urlJeObsazena($a)) {
                $poradiUrl++;
                $a[Sql::URL_AKCE] = $zakladUrl . '-' . $poradiUrl;
            }
        }
        // přepočet času
        $casy = self::dejCasyZFormulare($a, $puvodniAktivita);
        if ($casy === null) {
            if (!empty($a['den']) || !empty($a[Sql::ZACATEK]) || !empty($a[Sql::KONEC])) {
                chyba('Buďto vyplň den se začátkem i koncem, nebo nic. Čas byl zrušen.', false);
            }
            $a[Sql::ZACATEK] = null;
            $a[Sql::KONEC] = null;
        } else {
            [$zacatekCas, $konecCas] = $casy;

            if ($zacatekCas >= $konecCas) {
                chyba('Konec aktivity musí být po jejím začátku. Čas byl zrušen.', false);
                unset($a[Sql::ZACATEK], $a[Sql::KONEC]);
            } elseif (!self::jeCasZFormulareNaKrokuNeboPuvodni($a[Sql::ZACATEK], $puvodniAktivita?->zacatek())
                || !self::jeCasZFormulareNaKrokuNeboPuvodni($a[Sql::KONEC], $puvodniAktivita?->konec())
            ) {
                chyba('Začátek i konec aktivity musí být po čtvrthodinách. Čas se neuložil.', false);
                unset($a[Sql::ZACATEK], $a[Sql::KONEC]);
            } else {
                $a[Sql::ZACATEK] = $zacatekCas->formatDb();
                $a[Sql::KONEC] = $konecCas->formatDb();
            }
        }
        unset($a['den']);
        // extra položky kvůli sep. tabulkám
        $organizatori = $a['organizatori'] ?? [];
        unset($a['organizatori']);
        $popis = $a[Sql::POPIS];
        unset($a[Sql::POPIS]);

        // zpracování turnaje
        if (!empty($a[Sql::ID_TURNAJE])) {
            if (isset($a[Sql::TURNAJ_KOLO]) && $a[Sql::TURNAJ_KOLO] !== '') {
                $a[Sql::TURNAJ_KOLO] = (int)$a[Sql::TURNAJ_KOLO];
            } else {
                chyba('Zadej kolo turnaje', false);
            }
        } else {
            $a[Sql::TURNAJ_KOLO] = null;
        }
        $novyTurnajNazev = trim((string)($a['novy_turnaj_nazev'] ?? ''));
        unset($a['novy_turnaj_nazev']);
        if (($a[Sql::ID_TURNAJE] ?? '') === '__novy__') {
            if ($novyTurnajNazev !== '') {
                dbQuery(
                    'INSERT INTO turnaje (nazev, rok) VALUES ($0, $1)',
                    [0 => $novyTurnajNazev, 1 => ROCNIK],
                );
                $a[Sql::ID_TURNAJE] = dbInsertId();
            } else {
                chyba('Zadej název nového turnaje.', false);
                $a[Sql::ID_TURNAJE] = null;
            }
        } elseif (!empty($a[Sql::ID_TURNAJE])) {
            $a[Sql::ID_TURNAJE] = (int)$a[Sql::ID_TURNAJE];
        } else {
            $a[Sql::ID_TURNAJE] = null;
        }

        if (!empty($a[Sql::TEAMOVA]) && isset($a[Sql::TEAM_MIN], $a[Sql::TEAM_MAX]) && $a[Sql::TEAM_MIN] > $a[Sql::TEAM_MAX]) {
            chyba(
                sprintf(
                    'Minimální kapacita týmu (%d) nemůže být větší než maximální kapacita týmu (%d). Kapacity týmu byly zrušeny.',
                    $a[Sql::TEAM_MIN],
                    $a[Sql::TEAM_MAX],
                ),
                false,
            );
            unset($a[Sql::TEAMOVA], $a[Sql::TEAM_MIN], $a[Sql::TEAM_MAX]);
        }

        $zmenyAktivity = new ZmenyAktivitySPrihlasenymi($puvodniAktivita, $dataZFormulare);
        if ($zmenyAktivity->maZmenySPrihlasenymi() && !$potvrzenaZmenaUdajuSPrihlasenymi) {
            varovani(
                $zmenyAktivity->dejTextPotvrzeniZmenyUdajuSPrihlasenymi(),
                false,
            );
            return null;
        }

        $chyby = self::editorChyby($a);
        if ($chyby) {
            chyba(implode('<br>', $chyby), false);

            return null;
        }

        $tagIds = [];
        foreach ((array)post(self::TAGY_KLIC) as $tagId) {
            $tagId = (int)$tagId;
            if ($tagId > 0) {
                $tagIds[] = $tagId;
            }
        }

        $lokaceIds = [];
        foreach ((array)post(self::LOKACE_KLIC) as $lokaceId) {
            $lokaceId = (int)$lokaceId;
            if ($lokaceId > 0) {
                $lokaceIds[$lokaceId] = $lokaceId;
            }
        }
        // Hlavní místnost je nepovinná: prázdná znamená „automaticky“ a zvolená, která mezi vybranými místnostmi není
        // (organizátor ji odebral), se mezi místnosti zpátky nepřidá a platí taky „automaticky“, @see nastavLokacePodleIds
        $hlavniLokaceId = (int)post(self::HLAVNI_LOKACE_KLIC) ?: null;

        $obrazekSoubor = postFile(self::OBRAZEK_KLIC);
        $obrazekUrl = post(self::OBRAZEK_KLIC . 'Url');

        $odmenaZaHodinu = (int)post(self::ODMENA_ZA_HODINU_KLIC);

        $aktivita = self::uloz(
            data: $a,
            markdownPopis: $popis,
            organizatoriIds: $organizatori,
            lokaceIds: $lokaceIds,
            hlavniLokaceId: $hlavniLokaceId,
            tagIds: $tagIds,
            obrazekSoubor: $obrazekSoubor,
            obrazekUrl: $obrazekUrl,
            odmenaZaHodinu: $odmenaZaHodinu,
            maPravoNaProvadeniKorekci: $maPravoNaProvadeniKorekci,
        );
        self::varujBylaLiNejakaLokaceObsazena($aktivita);

        oznameni('Aktivita byla uložena', false);
        (new ProgramStaticFileGenerator($aktivita->systemoveNastaveni))->tryStartWorker();

        return $aktivita;
    }

    private static function varujBylaLiNejakaLokaceObsazena(Aktivita $aktivita): void
    {
        $seznamLokaci = $aktivita->seznamLokaci();
        if ($seznamLokaci === []) {
            return;
        }
        foreach ($seznamLokaci as $lokace) {
            $result = ImportSqlMappedValuesChecker::checkLocationByAccessibility(
                $lokace->id(),
                $aktivita->zacatek()?->format(DateTimeCz::FORMAT_DB),
                $aktivita->konec()?->format(DateTimeCz::FORMAT_DB),
                $aktivita,
                $aktivita->typ(),
                new ImportValuesDescriber(Urls::urlAdminDetailAktivity(null)),
            );
            if ($result->hasWarnings()) {
                foreach ($result->getWarnings() as $warning) {
                    varovani($warning, false);
                }
            }
            if ($result->hasErrorLikeWarnings()) {
                foreach ($result->getErrorLikeWarnings() as $errorLikeWarning) {
                    chyba($errorLikeWarning, false);
                }
            }
            if ($result->hasError()) {
                chyba($result->getError(), false);
            }
        }
    }

    /**
     * Cena brigádnické aktivity = odměna za hodinu × přesná délka (necelé hodiny poměrně, 1:15 = 1,25 ×)
     * zaokrouhlená na celé koruny, nebo null, když ji z daných údajů nejde spočítat a platí cena zadaná ručně.
     * @param array $data Pole odpovídající strukturou řádku DB, tedy se začátkem a koncem ve formátu DB
     */
    public static function vypocitejCenuBrigadnickeAktivity(array $data, int $odmenaZaHodinu): ?int
    {
        if (empty($data[Sql::TYP]) || (int)$data[Sql::TYP] !== TypAktivity::BRIGADNICKA
            || !$odmenaZaHodinu
            || empty($data[Sql::ZACATEK]) || empty($data[Sql::KONEC])
        ) {
            return null;
        }
        $trvaniVSekundach = (new \DateTimeImmutable($data[Sql::KONEC]))->getTimestamp() - (new \DateTimeImmutable($data[Sql::ZACATEK]))->getTimestamp();

        return $trvaniVSekundach > 0
            ? (int)round($odmenaZaHodinu * $trvaniVSekundach / 3600)
            : null;
    }

    public static function uloz(
        array   $data,
        ?string $markdownPopis,
        array   $organizatoriIds,
        array   $lokaceIds,
        ?int    $hlavniLokaceId,
        array   $tagIds,
        string  $obrazekSoubor = null,
        string  $obrazekUrl = null,
        int     $odmenaZaHodinu = null,
        ?bool   $maPravoNaProvadeniKorekci = null,
        SystemoveNastaveni $systemoveNastaveni = null,
    ): Aktivita {
        $data[Sql::BEZ_SLEVY] = (int)!empty($data[Sql::BEZ_SLEVY]);    // checkbox pro "bez_slevy"
        $data[Sql::NEDAVA_BONUS] = (int)!empty($data[Sql::NEDAVA_BONUS]); // checkbox pro "nedava_bonus"
        $nastavujeKorekci = empty($data[Sql::ID_AKCE]) /* nová aktivita */
                            || $maPravoNaProvadeniKorekci
                            || ($maPravoNaProvadeniKorekci === null && array_key_exists(Sql::PROBEHLA_KOREKCE, $data));
        if ($maPravoNaProvadeniKorekci
            || array_key_exists(Sql::PROBEHLA_KOREKCE, $data)/** editace korekce; reakce na změnu textu viz @see popis */
        ) {
            $data[Sql::PROBEHLA_KOREKCE] = (int)!empty($data[Sql::PROBEHLA_KOREKCE]); // checkbox pro "probehla_korekce"
        }
        $data[Sql::CENA] = (int)($data[Sql::CENA] ?? 0);
        if (array_key_exists(Sql::JAZYK, $data)) {
            $data[Sql::JAZYK] = JazykAktivity::zFormulare($data[Sql::JAZYK])->value;
        }

        if (empty($data[Sql::POPIS]) && empty($data[Sql::ID_AKCE])) {
            $data[Sql::POPIS] = 0; // uložíme později jako jako $markdownPopis,teď jenom vyřešíme "Field Sql::POPIS doesn't have a default value"
        }

        $teamova = !empty($data[Sql::TEAMOVA]);
        $data[Sql::TEAMOVA] = (int)$teamova; //checkbox pro "teamova"
        $data[Sql::TEAM_MIN] = $teamova
            ? (int)$data[Sql::TEAM_MIN]
            : null;
        $data[Sql::TEAM_MAX] = $teamova
            ? (int)$data[Sql::TEAM_MAX]
            : null;
        $data[Sql::TEAM_KAPACITA] = $teamova
            ? (!empty($data[Sql::TEAM_KAPACITA]) ? (int)$data[Sql::TEAM_KAPACITA] : null)
            : null;
        $data[Sql::TYM_SMAZAT_PO_EXPIRACI] = (int)($teamova && !empty($data[Sql::TYM_SMAZAT_PO_EXPIRACI]));

        if ($teamova) {
            // Vedoucí týmu může ručně nastavit kapacitu nižší, dokud je větší rovna team_min. V takovém
            // případě se NESMÍ kapacita změnit při např. úpravě popisu aktivity z adminu. DB trigger
            $data[Sql::KAPACITA] = ($data[Sql::TEAM_MAX] ?? 0) * ($data[Sql::TEAM_KAPACITA] ?? 1);
            $data[Sql::KAPACITA_F] = 0;
            $data[Sql::KAPACITA_M] = 0;
        } else {
            $data[Sql::KAPACITA] = !empty($data[Sql::KAPACITA])
                ? (int)$data[Sql::KAPACITA]
                : 0;
            $data[Sql::KAPACITA_F] = !empty($data[Sql::KAPACITA_F])
                ? (int)$data[Sql::KAPACITA_F]
                : 0;
            $data[Sql::KAPACITA_M] = !empty($data[Sql::KAPACITA_M])
                ? (int)$data[Sql::KAPACITA_M]
                : 0;
        }

        $data[Sql::PATRI_POD] = !empty($data[Sql::PATRI_POD])
            ? $data[Sql::PATRI_POD]
            : null;

        $data[Sql::CENA] = self::vypocitejCenuBrigadnickeAktivity($data, (int)$odmenaZaHodinu) ?? $data[Sql::CENA];

        $problemy = [];
        // uložení změn do akce_seznam
        if (empty($data[Sql::PATRI_POD]) && !empty($data[Sql::ID_AKCE])) {
            // editace jediné aktivity
            $puvodniStav = dbOneCol(<<<'SQL'
                SELECT stav FROM akce_seznam WHERE id_akce = $0
                SQL, [0 => $data[Sql::ID_AKCE]]);
            dbInsertUpdate('akce_seznam', $data);
            $aktivita = self::zId($data[Sql::ID_AKCE]);
            $aktivita->zalogujStavPoUlozeni($puvodniStav !== null && $puvodniStav !== false
                ? (int)$puvodniStav
                : null);
            $aktivita->nastavLokacePodleIds($lokaceIds, $hlavniLokaceId);
        } elseif (!empty($data[Sql::PATRI_POD])) {
            // editace aktivity z rodiny instancí
            $doHlavni = [Sql::URL_AKCE, Sql::POPIS, Sql::VYBAVENI];    // věci, které se mají změnit jen u hlavní (main) `instance
            $doAktualni = [Sql::ZACATEK, Sql::KONEC, Sql::ID_TURNAJE, Sql::TURNAJ_KOLO];       // věci, které se mají změnit jen u aktuální instance
            $aktivita = self::zId($data[Sql::ID_AKCE]);       // instance už musí existovat
            if (array_key_exists(ActivitiesImportSqlColumn::STAV, $data)) {
                // import posílá stav i beze změny, do logu jde jen opravdová změna
                if ((int)$data[ActivitiesImportSqlColumn::STAV] !== $aktivita->idStavu()) {
                    $aktivita->zmenStav((int)$data[ActivitiesImportSqlColumn::STAV]);
                }
                unset($data[ActivitiesImportSqlColumn::STAV]); // stav se může měnit jenom u jedné instance
            }
            $aktivita->nastavLokacePodleIds($lokaceIds, $hlavniLokaceId);
            // (zbytek se změní v obou)
            // určení hlavní aktivity
            $idHlavni = $aktivita->idHlavniAktivity();
            $patriPod = $data[Sql::PATRI_POD];
            unset($data[Sql::PATRI_POD]); // změny v hlavní aktivitě
            $zmenyHlavni = array_diff_key($data, array_flip($doAktualni));
            $zmenyHlavni[Sql::ID_AKCE] = $idHlavni;
            dbInsertUpdate('akce_seznam', $zmenyHlavni); // změny v konkrétní instanci
            $zmenyAktualni = array_diff_key($data, array_flip($doHlavni));
            dbInsertUpdate('akce_seznam', $zmenyAktualni); // změny u všech
            $zmenyVse = array_diff_key($data, array_flip(array_merge($doHlavni, $doAktualni)));
            unset($zmenyVse[Sql::PATRI_POD], $zmenyVse[Sql::ID_AKCE]); // id se nesmí updatovat!
            dbUpdate('akce_seznam', $zmenyVse, [Sql::PATRI_POD => $patriPod]);
        } else {
            // vkládání nové aktivity
            // inicializace hodnot pro novou aktivitu
            $data[Sql::ID_AKCE] = null;
            $data['rok'] = ROCNIK;
            if ($data[Sql::TEAMOVA]) $data[Sql::KAPACITA] = $data[Sql::TEAM_MAX] ?? 0; // při vytváření nové aktivity se kapacita inicializuje na max. teamu
            if (empty($data[Sql::NAZEV_AKCE])) $data[Sql::NAZEV_AKCE] = '(bez názvu)';
            if (empty($data[Sql::STAV])) {
                $data[Sql::STAV] = StavAktivity::NOVA;
            }
            if (!array_key_exists(Sql::PROBEHLA_KOREKCE, $data) && empty($data[Sql::ID_AKCE])) {
                $data[Sql::PROBEHLA_KOREKCE] = (int)dbOneCol(
                    'SELECT EXISTS(
                            SELECT 1
                            FROM akce_seznam a
                            WHERE a.nazev_akce = $0
                            AND a.popis_kratky = $2
                            AND a.probehla_korekce = 1
                            AND EXISTS(SELECT 1 FROM akce_seznam aa WHERE aa.popis = $1 AND aa.probehla_korekce = 1)
                        )',
                    [0 => $data[Sql::NAZEV_AKCE], 1 => $data[Sql::POPIS], 2 => $data[Sql::POPIS_KRATKY]],
                );
            }
            // vložení
            dbInsertUpdate(Sql::AKCE_SEZNAM_TABULKA, $data);
            $data[Sql::ID_AKCE] = dbInsertId();
            $aktivita = self::zId($data[Sql::ID_AKCE]);
            $aktivita->zalogujStavPoUlozeni(null);
            $aktivita->nastavLokacePodleIds($lokaceIds, $hlavniLokaceId);
            $aktivita->nova = true;
        }

        if ($obrazekSoubor) {
            $aktivita->obrazek(\Obrazek::zSouboru($obrazekSoubor));
        } elseif ($obrazekUrl) {
            $aktivita->obrazek(\Obrazek::zUrl($obrazekUrl));
        }
        $aktivita->organizatori($organizatoriIds);
        $aktivita->popis($markdownPopis, resetujKorekci: !$nastavujeKorekci);
        $aktivita->nastavTagyPodleIds($tagIds);

        $systemoveNastaveni ??= SystemoveNastaveni::zGlobals();
        $programStaticFilesGenerator = new ProgramStaticFileGenerator($systemoveNastaveni);
        $programStaticFilesGenerator->touchDirtyFlag(ProgramStaticFileType::AKTIVITY, tryStartWorker: false);
        $programStaticFilesGenerator->touchDirtyFlag(ProgramStaticFileType::POPISY, tryStartWorker: false);
        $programStaticFilesGenerator->touchDirtyFlag(ProgramStaticFileType::OBSAZENOSTI, tryStartWorker: false);

        return $aktivita;
    }

    public function id(): int
    {
        return (int)$this->a[Sql::ID_AKCE];
    }

    /**
     * @return Aktivita[] pole instancí této aktivity (vč. sebe sama, i pokud více
     *  instancí nemá)
     */
    private function instance(): array
    {
        if ($this->patriPod()) {
            $ids = dbOneArray('SELECT id_akce FROM akce_seznam WHERE patri_pod = $1', [$this->patriPod()]);

            return Aktivita::zIds($ids);
        }

        return [$this];
    }

    /**
     * @return int[] pole s ID instancí této aktivity (vč. sebe sama, i pokud více *  instancí nemá)
     */
    private function idInstanci(): array
    {
        if ($this->patriPod()) {
            $ids = dbOneArray('SELECT id_akce FROM akce_seznam WHERE patri_pod = $1', [$this->patriPod()]);

            return array_map(static function (
                $id,
            ) {
                return (int)$id;
            }, $ids);
        }

        return [$this->id()];
    }

    public function pocetInstanci(): int
    {
        if (!$this->a[Sql::PATRI_POD]) {
            return 0;
        }

        return (int)dbOneCol('SELECT COUNT(*) FROM akce_seznam WHERE patri_pod = $1', [$this->a[Sql::PATRI_POD]]);
    }

    public function hlavniAktivita(): Aktivita
    {
        if (!$this->a[Sql::PATRI_POD]) {
            return $this;
        }

        return static::zId($this->idHlavniAktivity());
    }

    public function idHlavniAktivity(): int
    {
        if (!$this->a[Sql::PATRI_POD]) {
            return $this->id();
        }
        if ($this->idHlavniAktivityCache !== null) {
            return $this->idHlavniAktivityCache;
        }
        $idHlavniAkce = dbOneCol('SELECT id_hlavni_akce FROM akce_instance WHERE id_instance = ' . $this->a[Sql::PATRI_POD]);
        if ($idHlavniAkce) {
            $this->idHlavniAktivityCache = (int)$idHlavniAkce;

            return $this->idHlavniAktivityCache;
        }
        throw new \RuntimeException("Chybí záznam o hlavní aktivitě pro instanci {$this->a[Sql::PATRI_POD]}");
    }

    public function jeHlavni(): bool
    {
        return $this->idHlavniAktivity() === $this->id();
    }

    public function jeInstance(): bool
    {
        return !$this->jeHlavni();
    }

    public function jeTeamova(): bool
    {
        return (bool)$this->a[Sql::TEAMOVA];
    }

    /**
     * Vytvoří novou instanci aktivity
     * @return self nově vytvořená instance
     */
    public function instancuj(): ?Aktivita
    {
        $lokaceIds = $this->seznamLokaciIdcka();
        $hlavniLokaceId = $this->getIdZvoleneHlavniLokace(); // automatická zůstane automatickou

        $akt = dbOneLine('SELECT * FROM akce_seznam WHERE id_akce=' . $this->id());
        //odstraníme id, url a popisek, abychom je nepoužívali/neduplikovali při vkládání
        //stav se vloží implicitní hodnota v DB
        unset($akt[Sql::ID_AKCE], $akt[Sql::URL_AKCE]);
        $akt[Sql::STAV] = StavAktivity::NOVA;
        $akt[Sql::VYBAVENI] = '';
        if ($akt[Sql::TEAMOVA]) {
            $akt[Sql::KAPACITA] = $akt[Sql::TEAM_MAX] ?? $akt[Sql::KAPACITA];
        }
        if ($akt[Sql::PATRI_POD]) { //aktivita už má instanční skupinu, použije se stávající
            dbInsert('akce_seznam', $akt);
            $idNoveAktivity = dbInsertId();
        } else { //aktivita je zatím bez instanční skupiny - vytvoříme
            dbBegin();
            try {
                $patriPod = $this->vytvorInstanci();
                $akt[Sql::PATRI_POD] = $patriPod;
                dbInsert('akce_seznam', $akt);
                $idNoveAktivity = dbInsertId();
                dbCommit();
            } catch (\Exception $exception) {
                dbRollback();
                throw $exception;
            }
        }

        // nastavení vlastností pomocí OO rozhraní
        $novaAktivita = self::zId($idNoveAktivity);
        if ($novaAktivita === null) {
            throw new \LogicException("Nepodařilo se načíst nově vytvořenou aktivitu s ID {$idNoveAktivity}");
        }

        $novaAktivita->nastavLokacePodleIds($lokaceIds, $hlavniLokaceId);
        $novaAktivita->nastavTagy($this->tagy());

        return $novaAktivita;
    }

    private function vytvorInstanci(): int
    {
        if ($this->patriPod()) {
            return $this->patriPod();
        }
        dbQuery('INSERT INTO akce_instance(id_hlavni_akce) VALUES ($1)', [$this->id()]);
        $patriPod = dbInsertId();
        dbQuery('UPDATE akce_seznam SET patri_pod = $1 WHERE id_akce = $2', [$patriPod, $this->id()]); // update původní aktivity

        return $patriPod;
    }

    /**
     * @param self[] $aktivity
     * @return bool jestli zadané aktivity jsou platným výběrem dalších kol
     *  stávající aktivity
     */
    protected function jsouDalsiKola(array $aktivity)
    {
        $dalsiKola = $this->dalsiKola();

        if (count($aktivity) !== count($dalsiKola)) {
            return false;
        }

        foreach ($this->dalsiKola() as $i => $varianty) {
            $idsVariant = [];
            foreach ($varianty as $varianta) {
                $idsVariant[] = $varianta->id();
            }

            $idVybraneVarianty = $aktivity[$i]->id();

            if (!in_array($idVybraneVarianty, $idsVariant)) {
                return false;
            }
        }

        return true;
    }

    /** Vrací celkovou kapacitu aktivity (pro non-teamové aktivity) */
    public function kapacita(): int
    {
        return (int)($this->a[Sql::KAPACITA] + $this->a[Sql::KAPACITA_M] + $this->a[Sql::KAPACITA_F]);
    }

    /**
     * @return array<int, Aktivita>
     */
    protected function kolekce(): array
    {
        return $this->kolekce;
    }

    /** Vrátí DateTime objekt konce aktivity */
    public function konec(): ?DateTimeCz
    {
        if ($this->a[Sql::KONEC] && is_string($this->a[Sql::KONEC])) {
            $this->a[Sql::KONEC] = new DateTimeCz($this->a[Sql::KONEC]);
        }

        return $this->a[Sql::KONEC]
            ?: null;
    }

    /**
     * @return string krátký popis aktivity (plaintext)
     */
    public function kratkyPopis()
    {
        return $this->a['popis_kratky'];
    }

    public function jazyk(): JazykAktivity
    {
        return JazykAktivity::tryFrom((string)($this->a[Sql::JAZYK] ?? ''))
            ?? JazykAktivity::vychozi();
    }

    /**
     * Místnosti aktivity, hlavní první (@see HlavniLokace), ostatní v pořadí místností.
     * @return array<Lokace>
     */
    public function seznamLokaci(): array
    {
        if (!isset($this->seznamLokaci)) {
            $this->prednactiMN(
                [
                    'atribut'      => 'seznamLokaci',
                    'cil'          => Lokace::class,
                    'tabulka'      => AkceLokaceSqlStruktura::AKCE_LOKACE_TABULKA,
                    'zdrojSloupec' => AkceLokaceSqlStruktura::ID_AKCE,
                    'cilSloupec'   => AkceLokaceSqlStruktura::ID_LOKACE,
                ],
                true,
            );
        }

        if (count($this->seznamLokaci) > 1) {
            usort($this->seznamLokaci, [Lokace::class, 'porovnejPodlePoradi']);
            $idHlavniLokace = HlavniLokace::vyber($this->seznamLokaci, $this->getIdZvoleneHlavniLokace())?->id();
            $this->seznamLokaci = [
                ...array_filter($this->seznamLokaci, static fn(Lokace $lokace): bool => $lokace->id() === $idHlavniLokace),
                ...array_filter($this->seznamLokaci, static fn(Lokace $lokace): bool => $lokace->id() !== $idHlavniLokace),
            ];
        }

        return $this->seznamLokaci;
    }

    /**
     * Výslovně zvolená, nebo automatická hlavní místnost (@see HlavniLokace), bez místností null.
     */
    public function hlavniLokace(): ?Lokace
    {
        return $this->seznamLokaci()[0] ?? null;
    }

    public function idHlavniLokace(): ?int
    {
        return $this->hlavniLokace()?->id();
    }

    /**
     * Hlavní místnost, kterou organizátor výslovně zvolil, null znamená „automaticky“ (@see HlavniLokace).
     */
    public function getIdZvoleneHlavniLokace(): ?int
    {
        $idZvoleneHlavniLokace = $this->a[Sql::ID_HLAVNI_LOKACE] ?? null;

        return $idZvoleneHlavniLokace !== null && $idZvoleneHlavniLokace !== ''
            ? (int)$idZvoleneHlavniLokace
            : null;
    }

    /**
     * Uloží místnosti aktivity a výslovně zvolenou hlavní místnost, v jedné transakci a jen s existujícími místnostmi.
     * Zvolená hlavní místnost, která mezi místnostmi není (třeba ji někdo z místností právě odebral), se mezi ně
     * nepřidá a uloží se null, tedy „automaticky“ (@see HlavniLokace).
     * @param array<int|string> $idckaLokaci
     */
    public function nastavLokacePodleIds(
        array $idckaLokaci,
        ?int  $hlavniLokaceId,
    ): void {
        $idckaLokaci = array_values(array_unique(array_map('intval', $idckaLokaci)));
        $idZvoleneHlavniLokace = $hlavniLokaceId !== null && in_array($hlavniLokaceId, $idckaLokaci, true)
            ? $hlavniLokaceId
            : null;
        self::overExistenciLokaci($idckaLokaci);

        dbBegin();
        try {
            if ($idckaLokaci === []) {
                dbQuery(<<<SQL
                    DELETE FROM akce_lokace
                    WHERE id_akce = {$this->id()}
                    SQL,
                );
            } else {
                // prázdné pole by dalo NOT IN (NULL), které nesmaže nic, proto zvlášť
                dbQuery(<<<SQL
                    DELETE FROM akce_lokace
                    WHERE id_akce = {$this->id()}
                        AND id_lokace NOT IN ($1)
                    SQL,
                    [1 => $idckaLokaci],
                );
                $valuesSql = implode(
                    ',',
                    array_map(
                        fn(
                            int $idLokace,
                        ): string => "({$this->id()}, $idLokace)",
                        $idckaLokaci,
                    ),
                );
                dbQuery(<<<SQL
                    REPLACE INTO akce_lokace(id_akce, id_lokace)
                    VALUES {$valuesSql}
                    SQL,
                );
            }
            dbQuery(<<<SQL
                UPDATE akce_seznam
                SET id_hlavni_lokace = $1
                WHERE id_akce = {$this->id()}
                SQL,
                [1 => $idZvoleneHlavniLokace],
            );
            dbCommit();
        } catch (\Throwable $throwable) {
            dbRollback();
            throw $throwable;
        }

        $this->a[Sql::ID_HLAVNI_LOKACE] = $idZvoleneHlavniLokace;
        $this->seznamLokaci = null;
    }

    /**
     * @param array<int> $idckaLokaci
     */
    private static function overExistenciLokaci(array $idckaLokaci): void
    {
        if ($idckaLokaci === []) {
            return;
        }
        $idckaExistujicichLokaci = array_map('intval', dbFetchColumn(<<<'SQL'
            SELECT id_lokace FROM lokace WHERE id_lokace IN ($0)
            SQL,
            [0 => $idckaLokaci],
        ));
        $idckaNeexistujicichLokaci = array_diff($idckaLokaci, $idckaExistujicichLokaci);
        if ($idckaNeexistujicichLokaci !== []) {
            throw new \InvalidArgumentException(sprintf(
                'Místnosti s ID %s neexistují.',
                implode(', ', $idckaNeexistujicichLokaci),
            ));
        }
    }

    public function popisLokaci(): string
    {
        return implode(', ', array_map(static function (
            Lokace $lokace,
        ) {
            return $lokace->__toString();
        }, $this->seznamLokaci()));
    }

    public function nazevLokaci(): string
    {
        return implode(', ', array_map(static function (
            Lokace $lokace,
        ) {
            return $lokace->nazev();
        }, $this->seznamLokaci()));
    }

    /**
     * Vrátí pole ID lokací, které jsou přiřazeny k aktivitě.
     * @return int[]
     */
    public function seznamLokaciIdcka(): array
    {
        return array_map(
            static fn(
                Lokace $lokace,
            ) => $lokace->id(),
            $this->seznamLokaci(),
        );
    }

    /**
     * Vrátí pole uživatelů, kteří jsou sledujícími na aktivitě .
     * @return Uzivatel[]
     */
    public function seznamSledujicich(): array
    {
        return $this->seznamUcastniku()[StavPrihlaseni::SLEDUJICI] ?? [];
    }

    /**
     * Vrátí pole uživatelů, kteří jsou přihlášeni k aktivitě, nebo na ní dokonce už dorazili .
     * @return Uzivatel[]
     */
    public function seznamPrihlasenychNeboDorazivsich(): array
    {
        return [
            ...$this->seznamUcastniku()[StavPrihlaseni::PRIHLASEN] ?? [],
            ...$this->seznamUcastniku()[StavPrihlaseni::PRIHLASEN_A_DORAZIL] ?? [],
            ...$this->seznamUcastniku()[StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK] ?? [],
        ];
    }

    /**
     * @return array<int, Uzivatel[]>
     */
    private function seznamUcastniku(): array
    {
        if (!isset($this->seznamUcastniku)) {
            if ($this->prednacitat) {
                // Celý ročník načteme jen jednou. Podle prihlaseniRaw() rozhodovat nejde: nedorazivší,
                // pozdě odhlášení a sledující jsou jen v akce_prihlaseni_spec, takže aktivita bez
                // přihlášených účastníky mít může. A aktivita bez účastníků v načteném ročníku chybí,
                // podle klíče v cache by se proto ročník načítal pořád znovu.
                $rok = $this->rok();
                if (!isset(self::$seznamUcastnikuNacteneRoky[$rok])) {
                    // array + array přidá nové záznamy s novými klíči, ale nepřepíše původní
                    self::$seznamUcastnikuCache += self::seznamUcastnikuAktivit(
                        Sql::AKCE_SEZNAM_TABULKA . '.' . Sql::ROK . '=' . $rok,
                    );
                    self::$seznamUcastnikuNacteneRoky[$rok] = true;
                }
                self::$seznamUcastnikuCache[$this->id()] ??= [];
                $this->seznamUcastniku = self::$seznamUcastnikuCache[$this->id()];
            } else {
                $this->seznamUcastniku = self::seznamUcastnikuAktivit(
                    'zdroj.id_akce=' . $this->id(),
                )[$this->id()] ?? [];
            }
        }

        return $this->seznamUcastniku;
    }

    private static function seznamUcastnikuAktivit(
        string                $where = 'TRUE',
    ): array {
        $data = dbFetchAll(
            <<<SQL
                SELECT zdroj.id_akce, zdroj.id_uzivatele, zdroj.id_stavu_prihlaseni
                FROM akce_prihlaseni AS zdroj
                JOIN akce_seznam on zdroj.id_akce = akce_seznam.id_akce
                WHERE {$where}
                UNION ALL
                SELECT zdroj.id_akce, zdroj.id_uzivatele, zdroj.id_stavu_prihlaseni
                FROM akce_prihlaseni_spec AS zdroj
                JOIN akce_seznam on zdroj.id_akce = akce_seznam.id_akce
                WHERE {$where}
            SQL,
        );

        $idsUcasnikuPodleAkceAStavu = [];
        foreach ($data as [Sql::ID_AKCE => $idAktivity, 'id_uzivatele' => $idUzivatele, 'id_stavu_prihlaseni' => $idStavuPrilaseni]) {
            $idsUcasnikuPodleAkceAStavu[$idAktivity][$idStavuPrilaseni][] = $idUzivatele;
        }
        $seznamUcastniku = [];
        foreach ($idsUcasnikuPodleAkceAStavu as $idAktivity => $idsUcasnikuPodleStavu) {
            foreach ($idsUcasnikuPodleStavu as $idStavuPrihlaseni => $idsUcasnikuSeStejnymStavem) {
                $seznamUcastniku[(int)$idAktivity][(int)$idStavuPrihlaseni] = Uzivatel::zIds(
                    $idsUcasnikuSeStejnymStavem,
                    true,
                );
            }
        }

        return $seznamUcastniku;
    }

    public function nazev(): string
    {
        return (string)$this->a[Sql::NAZEV_AKCE];
    }

    /**
     * Aktivita negeneruje slevu ("bonus") organizátorovi
     * @deprecated Použij nedavaBonus
     */
    public function nedavaSlevu(): bool
    {
        return $this->nedavaBonus();
    }

    /**
     * @return bool Zda vypravěč za vedení této aktivity nedostane od Gameconu finanční bonus.
     */
    public function nedavaBonus()
    {
        return (bool)$this->a[Sql::NEDAVA_BONUS];
    }

    /**
     * Jestli objekt aktivity představuje nově vytvořený řádek v databázi, nebo
     * byl jenom z DB načten.
     * @return bool false - načtený z databáze, true - nový, vložený do databáze
     */
    public function nova()
    {
        return $this->nova;
    }

    /**
     * Vrací absolutní adresu k obrázku aktivity. Ošetřeno cacheování.
     */
    public function obrazek(\Obrazek $obrazek = null): ?\Nahled
    {
        $soubor = $this->cestaObrazku();
        if (!$obrazek) {
            try {
                return \Nahled::zeSouboru($soubor)->pasuj(400);
            } catch (\Exception $e) {
                return null;
            }
        }
        $obrazek->fitCrop(2048, 2048);
        $obrazek->uloz($soubor);

        return null;
    }

    public function cestaObrazku(): string
    {
        return rtrim(WWW, '/') . '/soubory/systemove/aktivity/' . $this->a[Sql::URL_AKCE] . '.jpg';
    }

    public function maObrazek(): bool
    {
        return file_exists($this->cestaObrazku());
    }

    public function urlObrazku(): string
    {
        return rtrim(URL_WEBU, '/') . '/soubory/systemove/aktivity/' . $this->a[Sql::URL_AKCE] . '.jpg';
    }

    /** (Správný) alias pro obsazenostHtml() */
    public function obsazenost()
    {
        return $this->obsazenostHtml();
    }

    /** Vrátí html kód s políčky určujícímí obsazenost */
    public function obsazenostHtml()
    {
        $prihlasenoMuzu = $this->pocetPrihlasenychMuzu(); // počty
        $prihlasenoZen = $this->pocetPrihlasenychZen();
        $prihlasenoCelkem = $prihlasenoMuzu + $prihlasenoZen;
        $kapacitaMuzi = (int)$this->a[Sql::KAPACITA_M]; // kapacity
        $kapacitaZeny = (int)$this->a[Sql::KAPACITA_F];
        $kapacitaUniverzalni = (int)$this->a[Sql::KAPACITA];
        $kapacitaCelkova = $kapacitaUniverzalni + $kapacitaMuzi + $kapacitaZeny;
        if (!$kapacitaCelkova) {
            return '';
        }
        if ($this->tymova() && $this->tymovaKapacita() !== null) {
            // Týmová aktivita se plní po týmech, ne po hlavách - stejně jako obsazenostObj() pro program.
            $obsazenostTymu = $this->pocetPrihlasenychTymu() . '/' . $this->tymovaKapacita();

            return !$this->prihlasovatelna() && !$this->probehnuta()
                ? " <span class=\"neprihlasovatelna\">($obsazenostTymu)</span>"
                : " ($obsazenostTymu)";
        }
        if (!$this->prihlasovatelna() && !$this->probehnuta()) { // u proběhnutých aktivit se zobrazí čísla. Možno měnit.
            return " <span class=\"neprihlasovatelna\">($prihlasenoCelkem/$kapacitaCelkova)</span>";
        }
        return match ($this->volnoPro()) {
            VolnoProEnum::PRO_VSECHNY,
            VolnoProEnum::PLNO     => " ({$prihlasenoCelkem}/{$kapacitaCelkova})",
            VolnoProEnum::JEN_ZENY => ' <span class="f">(' . $prihlasenoZen . '/' . $kapacitaZeny . ')</span>' .
                       ' <span class="m">(' . $prihlasenoMuzu . '/' . ($kapacitaMuzi + $kapacitaUniverzalni) . ')</span>',
            VolnoProEnum::JEN_MUZI => ' <span class="f">(' . $prihlasenoZen . '/' . ($kapacitaZeny + $kapacitaUniverzalni) . ')</span>' .
                       ' <span class="m">(' . $prihlasenoMuzu . '/' . $kapacitaMuzi . ')</span>',
        };
    }

    /**
     * ApiObsazenost
     */
    public function obsazenostObj()
    {
        $prihlasenoMuzu = $this->pocetPrihlasenychMuzu(); // počty
        $prihlasenoZen = $this->pocetPrihlasenychZen();
        $kapacitaMuzi = (int)$this->a[Sql::KAPACITA_M]; // kapacity
        $kapacitaZeny = (int)$this->a[Sql::KAPACITA_F];
        $kapacitaUniverzalni = (int)$this->a[Sql::KAPACITA];

        $res = [
            'm'  => $prihlasenoMuzu,
            'f'  => $prihlasenoZen,
            'km' => $kapacitaMuzi,
            'kf' => $kapacitaZeny,
            'ku' => $kapacitaUniverzalni,
        ];

        if ($this->tymova()) {
            $kapacitaTymu = $this->tymovaKapacita() ?? 0;
            $prihlasenoTymu = $this->pocetPrihlasenychTymu();
            $res["kt"] = $kapacitaTymu;
            $res["t"] = $prihlasenoTymu;
        }

        return $res;
    }

    /**
     * Odhlásí uživatele z aktivity
     * @todo kontroly? (např. jestli je aktivní přihlašování?) (administrativní
     *  odhlašování z DrD počítá s možnosti odhlásit např. od semifinále dál)
     */
    public function odhlas(
        \Uzivatel $u,
        \Uzivatel $odhlasujici,
        string    $zdrojOdhlaseni,
                  $params = 0,
    ) {
        if (!$this->prihlasen($u)) {
            return; // ignorovat pokud přihlášen není tak či tak
        }

        // Stav zaplněnosti před odhlášením – zjistíme rozdíl oproti stavu po odhlášení,
        // abychom sledujícím poslali mail jen o místě, které se opravdu nově uvolnilo.
        $volnoProPredOdhlasenim = $this->volnoPro();

        $tym = $this->tymova()
            ? AktivitaTym::najdiPodleUzivateleAktivity($u->id(), $this->id())
            : null ;
        if ($this->tymova() && $tym) {
            if ($params & self::ODEMKNI_TYM_ODHLASENIM) {
                $tym->odemkni();
            } elseif (!($params & self::IGNOROVAT_ZAMCENI_TYMU)) {
                $tym->zkontrolujZeNeniZamceny();
            }

            if ($tym && !($params & self::IGNOROVAT_TURNAJ)) {
                $aktivityTymuParams = $params | self::IGNOROVAT_TURNAJ | self::IGNOROVAT_ZAMCENI_TYMU;
                foreach ($tym->dalsiAktivity($this->id()) as $dalsiAktivita) {
                    $dalsiAktivita->odhlas($u, $odhlasujici, $zdrojOdhlaseni, $aktivityTymuParams); // spoléhá na odolnost proti odhlašování z aktivit kde uživatel není
                }
            }
        } elseif ($this->jeSoucastiTurnaje() && !($params & self::IGNOROVAT_TURNAJ)) {
            $aktivityProKolo = $this->turnaj()->idAktivitProKola();
            unset($aktivityProKolo[$this->turnajKolo()]);
            $dalsiAktivityIds = $aktivityProKolo
                ? array_merge(...array_values($aktivityProKolo))
                : [];
            $turnajParams = $params | self::IGNOROVAT_TURNAJ;
            foreach (Aktivita::zIds($dalsiAktivityIds) as $dalsiAktivita) {
                $dalsiAktivita->odhlas($u, $odhlasujici, $zdrojOdhlaseni, $turnajParams);
            }
        }

        // reálné odhlášení
        $idAktivity = $this->id();
        $idUzivatele = $u->id();
        $prihlasenOd = $this->prihlasenOd($u) ?? $this->systemoveNastaveni->ted(); // prihlasenOd by tady mělo být vždy, ale pro jistotu...
        // Rezervaci kostýmu smaže s přihláškou cizí klíč a nic neohlásí, e-mail se proto řídí stavem před smazáním.
        // Čte se pod zámkem přihlášky, který drží každá změna rezervace, takže je to ta, kterou smaže kaskáda.
        $pujcovnaKostymu = PujcovnaKostymu::zSystemovehoNastaveni($this->systemoveNastaveni);
        dbBegin();
        try {
            dbQuery(<<<'SQL'
SELECT 1 FROM akce_prihlaseni WHERE id_akce = $0 AND id_uzivatele = $1 FOR UPDATE
SQL, [$idAktivity, $idUzivatele]);
            $rezervaceKostymu = $pujcovnaKostymu->rezervaceUcastnika($idAktivity, $idUzivatele);
            dbQuery("DELETE FROM akce_prihlaseni WHERE id_uzivatele=$idUzivatele AND id_akce=$idAktivity");
            dbCommit();
        } catch (\Throwable $chyba) {
            dbRollback();
            throw $chyba;
        }
        $this->dejPrezenci()->zalogujOdhlaseni($u, $odhlasujici, $zdrojOdhlaseni);
        if ($this->systemoveNastaveni->kontrolovatPokutuZaOdhlaseni()
            && !($params & self::BEZ_POKUT)
            && $this->cenaZaklad() > 0 // aktivita zdarma nemá storno – a bez záznamu POZDE_ZRUSIL nezůstane zablokovaná v programu (jde se znovu přihlásit)
            && (
                $this->zbyvaHodinDoZacatku() < $this->systemoveNastaveni->kolikHodinPredAktivitouUzJePokutaZaOdhlaseni()
                && $this->nestihlRychleOdhlaseniBezPokuty($prihlasenOd, $this->systemoveNastaveni)
            )
        ) { // pokuta aktivní
            dbQuery(<<<SQL
INSERT INTO akce_prihlaseni_spec SET id_uzivatele=$idUzivatele, id_akce=$idAktivity, id_stavu_prihlaseni=$0
ON DUPLICATE KEY UPDATE id_stavu_prihlaseni=$0
SQL,
                [StavPrihlaseni::POZDE_ZRUSIL],
            );
        }

        if ($this->tymova()) {
            AktivitaTym::odhlasUzivateleOdTymu($idUzivatele, $idAktivity);
        }
        $this->refresh();

        // Poslání mailu lidem na watchlistu. Uvolnit se mohlo místo pro jedno pohlaví (genderové) i pro
        // obě (univerzální), proto porovnáme zaplněnost před a po odhlášení a mailujeme jen sledující těch
        // pohlaví, pro která volné místo předtím nebylo a teď je (jinak se pro ně nic nového neuvolnilo).
        // Sledovat lze i genderově plnou aktivitu (volnoPro() === JEN_ZENY/JEN_MUZI), ne jen beznadějně plnou.
        $pohlaviSNoveUvolnenymMistem = array_values(array_filter(
            $this->volnoPro()->pohlaviSVolnymMistem(),
            static fn (string $pohlavi): bool => ! $volnoProPredOdhlasenim->proPohlaviJeVolno($pohlavi),
        ));
        if ($pohlaviSNoveUvolnenymMistem && ! ($params & self::NEPOSILAT_MAILY_SLEDUJICIM)) {
            $this->poslatMailSledujicim($pohlaviSNoveUvolnenymMistem);
        }

        $this->touchDirtyFlag(ProgramStaticFileType::OBSAZENOSTI);

        $u->finance()->prepoctiSlevuNaJednuAktivitu();

        if ($rezervaceKostymu !== null) {
            $pujcovnaKostymu->oznamUvolneni($rezervaceKostymu, $this, $u);
        }
    }

    private function touchDirtyFlag(ProgramStaticFileType $flag): void
    {
        // tryStartWorker: false — invalidace v rámci běžných operací jen označí cache;
        // worker se spustí příští HTTP request / cron / explicitní volání.
        (new ProgramStaticFileGenerator($this->systemoveNastaveni))
            ->touchDirtyFlag($flag, tryStartWorker: false);
    }

    private function nestihlRychleOdhlaseniBezPokuty(
        \DateTimeImmutable $prihlasenOd,
        SystemoveNastaveni $systemoveNastaveni,
    ): bool {
        return $prihlasenOd->modify("+{$systemoveNastaveni->kolikMinutJeOdhlaseniBezPokuty()} minutes")->getTimestamp() < $systemoveNastaveni->ted()->getTimestamp();
    }

    public function dejPrezenci(): AktivitaPrezence
    {
        if (!$this->prezence) {
            $this->prezence = new AktivitaPrezence($this, $this->systemoveNastaveni, $this->dejFilesystem());
        }

        return $this->prezence;
    }

    private function dejFilesystem(): Filesystem
    {
        if (!$this->filesystem) {
            $this->filesystem = new Filesystem();
        }

        return $this->filesystem;
    }

    /**
     * Odhlásí uživatele ze sledujících aktivity (watchlistu)
     */
    public function odhlasSledujiciho(
        Uzivatel  $u,
        ?Uzivatel $odhlasujici,
    ) {
        if (!$u->prihlasenJakoSledujici($this)) { // Ignorovat pokud není přihlášen jako sledující
            return;
        }
        // Uložení odhlášení do DB
        dbQuery(
            "DELETE FROM akce_prihlaseni_spec WHERE id_uzivatele=$0 AND id_akce=$1 AND id_stavu_prihlaseni=$2",
            [$u->id(), $this->id(), StavPrihlaseni::SLEDUJICI],
        );
        $this->dejPrezenci()->zalogujZeSeOdhlasilJakoSledujici($u, $odhlasujici);
        $this->refresh();
    }

    /**
     * Odhlásí ze všech sledování aktivit ve stejný čas jako aktivita po přihlášení na aktivitu.
     * @return bool True pokud došlo k odhlášení nějakých sledování
     */
    public function odhlasZeSledovaniAktivitVeStejnemCase(
        Uzivatel $u,
        Uzivatel $odhlasujici,
    ): bool {
        $konfliktniAktivity = self::zIds(dbOneArray("
      SELECT p.id_akce
      FROM akce_prihlaseni_spec p
      JOIN akce_seznam a ON a.id_akce = p.id_akce
      WHERE
        p.id_stavu_prihlaseni = $3 AND
        p.id_uzivatele = $0 AND
        NOT (a.konec <= $1 OR $2 <= a.zacatek) -- aktivita 'a' se kryje s aktuální aktivitou
    ", [
            $u->id(), $this->a[Sql::ZACATEK], $this->a[Sql::KONEC], StavPrihlaseni::SLEDUJICI,
        ]));
        foreach ($konfliktniAktivity as $aktivita) {
            $aktivita->odhlasSledujiciho($u, $odhlasujici);
        }

        return count($konfliktniAktivity) > 0;
    }

    /** Vráti aktivitu ze stavu připravená do stavu publikovaná */
    public function odpriprav()
    {
        if ($this->idStavu() === StavAktivity::PUBLIKOVANA) {
            return;
        }
        if ($this->idStavu() !== StavAktivity::PRIPRAVENA) {
            throw new \Chyba('Aktivita není v stavu "připravená"');
        }
        $this->zmenStav(StavAktivity::PUBLIKOVANA);
    }

    /**
     * Vrátí pole uživatelů, kteří jsou organizátory této aktivity. Při zadaném
     * parametru poli ID nastaví tyto organizátory.
     * @return Uzivatel[]|void
     */
    public function organizatori(
        array                 $ids = null,
    ) {

        if ($ids !== null) {
            if ($ids) {
                $values = array_map(
                    fn(
                        int $id,
                    ) => '(' . $this->id() . ',' . (int)$id . ')',
                    $ids,
                );
                $valuesSql = implode(',', $values);
                dbQuery(<<<SQL
                INSERT IGNORE INTO akce_organizatori(id_akce, id_uzivatele)
                VALUES {$valuesSql}
                SQL,
                );
            }
            dbQuery(
                'DELETE FROM akce_organizatori WHERE id_akce = $0 AND id_uzivatele NOT IN ($1)',
                [0 => $this->id(), 1 => $ids],
            );

            return;
        }

        if (!isset($this->organizatori)) {
            $this->organizatori = Uzivatel::zIds($this->dejOrganizatoriIds(), true);
        }

        return $this->organizatori;
    }

    /**
     * @return array<int>
     */
    public function dejOrganizatoriIds(): array
    {
        if ($this->organizatoriIds === null) {
            $this->organizatoriIds = array_map(
                'intval',
                array_filter(explode(',', $this->organizatoriRaw()), static fn(
                    string $id,
                ) => $id !== ''),
            );
        }

        return $this->organizatoriIds;
    }

    /**
     * @return string[]|\ArrayIterator Vrátí iterátor jmen organizátorů v lidsky čitelné podobě.
     */
    public function orgJmena()
    {
        $jmena = new \ArrayIteratorToString();
        foreach ($this->organizatori() as $o) {
            $jmena[] = $o->jmenoNick();
        }

        return $jmena;
    }

    /**
     * @return string[]|\ArrayIterator Vrátí iterátor veřejných jmen organizátorů.
     */
    public function orgJmenaNaWebu()
    {
        $jmena = new \ArrayIteratorToString();
        foreach ($this->organizatori() as $o) {
            $jmena[] = $o->jmenoNaWebu();
        }

        return $jmena;
    }

    /**
     * @return string[]|\ArrayIterator Vrátí iterátor loginů organizátorů
     */
    public function orgLoginy()
    {
        $loginy = new \ArrayIteratorToString();
        foreach ($this->organizatori() as $o) {
            $loginy[] = $o->login();
        }

        return $loginy;
    }

    /** Alias */
    public function otoc()
    {
        $this->refresh();
    }

    public function patriPodAktivitu(): ?Aktivita
    {
        $patriPodInstanciId = $this->patriPod();
        if (!$patriPodInstanciId) {
            return null;
        }
        $hlavniAktivitaId = dbOneCol(<<<SQL
SELECT akce_instance.id_hlavni_akce FROM akce_instance
WHERE akce_instance.id_instance = $1
SQL
            , [$patriPodInstanciId],
        );
        if (!$hlavniAktivitaId) {
            trigger_error("Aktivita {$this->id()} tvrdí, že je instancí aktivity {$hlavniAktivitaId}, ale v tabulce instancí taková není.", E_USER_WARNING);

            return null;
        }
        $hlavniAktivita = Aktivita::zId($hlavniAktivitaId);
        if (!$hlavniAktivita) {
            trigger_error("Aktivita {$this->id()} tvrdí, že je instancí aktivity {$hlavniAktivitaId}, ale taková aktivita neexistuje.", E_USER_WARNING);

            return null;
        }

        return $hlavniAktivita;
    }

    /** Skupina (id) aktivit. Spíše hack, raději refaktorovat */
    public function patriPod(): ?int
    {
        return $this->a[Sql::PATRI_POD]
            ? (int)$this->a[Sql::PATRI_POD]
            : null;
    }

    public function popisId(): ?int
    {
        // Historicky šlo o FK do tabulky `texty`. Ta byla odstraněna 2025-11-10
        // a `akce_seznam.popis` obsahuje přímo markdown. Jako identifikátor pro
        // spojení `aktivity.json` <-> `popisy.json` ve frontendu používáme id
        // aktivity — je vždy přítomné, unikátní a stabilní. (Dřívější
        // `(int)$popis` z textu vracelo 0 pro většinu popisů, takže se všechny
        // aktivity se stejným „popisId“ mapovaly na jeden popis — ukazovala se
        // anotace jiné aktivity.)
        return $this->id();
    }

    /**
     * Vrátí formátovaný (html) popisek aktivity; anglická aktivita má anglickou typografii (uvozovky “…”), ostatní českou
     */
    public function popis(
        string $popis = null,
        bool   $resetujKorekci = false,
    ) {
        if ($popis === null) {
            return markdown($this->a[Sql::POPIS], $this->jazyk()->getJazykTextu());
        }
        $oldPopis = $this->a[Sql::POPIS];
        $zmeny = [];
        // popis musíme změnit všem aktivitám, které "patří pod" jinou, i kdyby se text nezměnil, abychom ho případně rozkopírovali kde ještě není
        if ($this->a[Sql::PATRI_POD] || $popis !== $oldPopis) {
            $zmeny[Sql::POPIS] = $popis;
        }
        if ($resetujKorekci && $popis !== $oldPopis) {
            $zmeny[Sql::PROBEHLA_KOREKCE] = 0;
        }

        if ($zmeny === []) {
            return $popis;
        }
        dbUpdate(
            Sql::AKCE_SEZNAM_TABULKA,
            $zmeny,
            $this->a[Sql::PATRI_POD]
                ? [Sql::PATRI_POD => $this->a[Sql::PATRI_POD]]
                : [Sql::ID_AKCE => $this->id()],
        );
        $this->a[Sql::POPIS] = $popis;

        return $popis;
    }

    public function getPopisRaw(): ?string
    {
        return $this->a[Sql::POPIS]
            ?: null;
    }

    /**
     * Vrátí form(y) s vybírátky plus a mínus pro změny počtů míst teamových akt.
     * @todo parametry typu komplexnost výpisu a že nemůže měnit kdokoli aktivut
     * ale jen ten kdo je na ni přihlášený (vs. orgové v adminu)
     */
    protected function plusminus(
        Uzivatel $u = null,
                 $parametry = 0,
    ) {
        // kontroly
        if (!$this->a[Sql::TEAMOVA] || $this->a[Sql::STAV] != StavAktivity::AKTIVOVANA) return '';
        if ($parametry & self::PLUSMINUS && (!$u || !$this->prihlasen($u))) return '';
        // tisk formu
        $out = '';
        if ($this->a[Sql::TEAM_MAX] > $this->a[Sql::KAPACITA]) {
            $out .= ' <form method="post" style="display:inline"><input type="hidden" name="' . self::PN_PLUSMINUSP . '" value="' . $this->id() . '"><a href="#" onclick="this.parentNode.submit(); return false">▲</a></form>';
        }
        if ($this->a[Sql::TEAM_MIN] < $this->a[Sql::KAPACITA] && $this->pocetPrihlasenych() < $this->a[Sql::KAPACITA]) {
            $out .= ' <form method="post" style="display:inline"><input type="hidden" name="' . self::PN_PLUSMINUSM . '" value="' . $this->id() . '"><a href="#" onclick="this.parentNode.submit(); return false">▼</a></form>';
        }

        return $out;
    }

    /** Zpracuje formy na měnění počtu míst team. aktivit */
    protected static function plusminusZpracuj($reload = true)
    {
        $idAktivity = post(self::PN_PLUSMINUSP) ?: post(self::PN_PLUSMINUSM);
        if (!$idAktivity) {
            return;
        }
        $delta = post(self::PN_PLUSMINUSP) ? '+ 1' : '- 1';
        dbQueryS("UPDATE akce_seznam SET kapacita = kapacita {$delta} WHERE id_akce = \$1", [$idAktivity]);
        self::zId($idAktivity)->touchDirtyFlag(ProgramStaticFileType::OBSAZENOSTI);
        if ($reload) back();
    }

    /**
     * Pošle sledujícím mail o uvolněném místě. Adresáty omezí na pohlaví, pro která se místo uvolnilo –
     * ostatní se stejně nemají kam nově přihlásit.
     *
     * @param list<string> $pohlaviSVolnymMistem kódy pohlaví ({@see Pohlavi}), pro která se místo uvolnilo
     */
    private function poslatMailSledujicim(array $pohlaviSVolnymMistem): void
    {
        $idsSledujicich = dbOneArray(<<<'SQL'
            SELECT uzivatele_hodnoty.id_uzivatele
            FROM akce_prihlaseni_spec
            JOIN uzivatele_hodnoty ON uzivatele_hodnoty.id_uzivatele = akce_prihlaseni_spec.id_uzivatele
            WHERE akce_prihlaseni_spec.id_akce = $0
              AND akce_prihlaseni_spec.id_stavu_prihlaseni = $1
              AND uzivatele_hodnoty.pohlavi IN ($2)
            SQL, [$this->id(), StavPrihlaseni::SLEDUJICI, $pohlaviSVolnymMistem]);
        if ($idsSledujicich === []) {
            return;
        }
        $sablony = EmailoveSablony::zGlobals();
        foreach (Uzivatel::zIds($idsSledujicich) as $sledujici) {
            $jazyk = $sablony->jazykProUcet(KodEmailoveSablonyEnum::UVOLNENE_MISTO, $sledujici);
            $sablony->vytvorMail(KodEmailoveSablonyEnum::UVOLNENE_MISTO, [
                'aktivita' => $this->nazev(),
                'cas'      => HodnotyEmailuVJazyce::terminAktivity($this, $jazyk),
            ], $jazyk)
                ->adresat($sledujici->mail())
                ->odeslat();
        }
    }

    // todo(tym): tenhle rekurzivní konstrukt nepůsobí správně
    /**
     *  Přihlásí uživatele na aktivitu.
     *  Pro tymovky:
     *  - pokud není předaný tým, pokusí se ho založit
     *  - pokud je aktivita turnaj s více termíny v jednom kole tak přihlášení na samotné aktivity přeskočí
     *
     * @throws \Chyba
     */
    public function prihlas(
        Uzivatel $uzivatel,
        Uzivatel $prihlasujici,
        int      $parametry = 0,
        bool     $jenPritomen = false,
        bool     $hlaskyVeTretiOsobe = false,
        ?AktivitaTym $tym = null,
    ): bool {
        if ($this->prihlasen($uzivatel)) {
            return false;
        }
        $idAktivity = $this->id();
        $idUzivatele = $uzivatel->id();
        $zakladaTym = $this->tymova() && $tym == null;

        if ($zakladaTym) {
            $tym = AktivitaTym::zalozPrazdnyTym($idUzivatele, $idAktivity, !!($parametry & self::IGNOROVAT_LIMIT));
        }

        if ($this->jeSoucastiTurnaje() && $tym
            && $tym->jeRozpracovany()
            && !$tym->maPrirazeneVsechnaKolaTurnaje()
        ) {
            $prirazeny = $this->turnaj()?->priradTymNaAutomatickaKola($tym) ?? false;
            if (!$prirazeny) {
                return false;
            }
        }

        $dalsiAktivityTymu = [];
        if ($tym && !($parametry & self::IGNOROVAT_TURNAJ)) {
            $dalsiAktivityTymuIds = $tym->idDalsichAktivit($this->id());
            $dalsiAktivityTymu = Aktivita::zids($dalsiAktivityTymuIds);
        } elseif ($this->jeSoucastiTurnaje() && !($parametry & self::IGNOROVAT_TURNAJ)) {
            $aktivityProKolo = $this->turnaj()->idAktivitProKola();
            unset($aktivityProKolo[$this->turnajKolo()]);
            $dalsiAktivityTymuIds = $aktivityProKolo
                ? array_merge(...array_values($aktivityProKolo))
                : [];
            $dalsiAktivityTymu = Aktivita::zids($dalsiAktivityTymuIds);
        }

        $this->zkontrolujZdaSeMuzePrihlasit(
            $uzivatel,
            $prihlasujici,
            $parametry,
            $jenPritomen,
            $hlaskyVeTretiOsobe,
            $tym,
            $dalsiAktivityTymu,
        );

        // přihlášení na zbylé aktivity turnaje
        if (!($parametry & self::IGNOROVAT_TURNAJ)) {
            $parametryDalsichAktivit = $parametry
                | self::IGNOROVAT_TURNAJ | self::IGNOROVAT_KONTROLY
                ;
            foreach ($dalsiAktivityTymu as $aktivitaTymu) {
                $aktivitaTymu->prihlas($uzivatel, $prihlasujici, $parametryDalsichAktivit, $jenPritomen, $hlaskyVeTretiOsobe, $tym);
            }
        }

        // odhlášení náhradnictví v kolidujících aktivitách
        $this->odhlasZeSledovaniAktivitVeStejnemCase($uzivatel, $prihlasujici); // přihlášení na samu aktivitu (uložení věcí do DB)

        dbBegin();
        try {
            // Lock the activity row to prevent race conditions on capacity check
            dbQuery(
                'SELECT id_akce FROM akce_seznam WHERE id_akce=$0 FOR UPDATE',
                [$idAktivity],
            );

            // Re-check capacity with fresh data inside the lock
            $this->refresh();
            if (! (self::IGNOROVAT_LIMIT & $parametry) && ! $this->volnoPro()->proPohlaviJeVolno($uzivatel->pohlavi())) {
                dbCommit();
                throw new \Chyba(hlaska('plno'));
            }

            if ($this->tymova()) {
                $idTymu = $tym ? $tym->getId() : 0;
                // tady už ke kontrole na přihlášení došlo předtím.
                AktivitaTym::prihlasUzivateleDoTymu($idUzivatele, $idAktivity, $idTymu);
            }

            dbQuery(
                'INSERT INTO akce_prihlaseni SET id_uzivatele=$0, id_akce=$1, id_stavu_prihlaseni=$2',
                [$idUzivatele, $idAktivity, StavPrihlaseni::PRIHLASEN],
            );

            $zmenaPrihlaseni = $this->dejPrezenci()->zalogujPrihlaseni($uzivatel, $prihlasujici);
            // vrací se, storno rušíme a započítáme cenu za běžnou návštěvu aktivity
            $this->zrusPredchoziStornoPoplatek($uzivatel);

            dbCommit();
        } catch (\Throwable $throwable) {
            dbRollback();
            throw $throwable;
        }

        $this->refresh();

        $this->touchDirtyFlag(ProgramStaticFileType::OBSAZENOSTI);

        $uzivatel->finance()->prepoctiSlevuNaJednuAktivitu();

        // o dalších aktivitách turnaje či týmu (IGNOROVAT_TURNAJ) se nepíše, upozornění bylo jen o aktivitě, na kterou
        // se hlásí
        if (!($parametry & self::IGNOROVAT_TURNAJ)) {
            $this->informujSefaSekceOMladsimUcastnikovi($uzivatel, $prihlasujici, $zmenaPrihlaseni->idLogu());
        }

        return true;
    }

    /**
     * Po uloženém přihlášení: je-li účastník na aktivitě mladší, než je její věk, zařídí, aby o tom šéf sekce věděl,
     * a zapíše to k přihlášení ($idLoguPrihlaseni, akce_mladsi_ucastnik_sef_informovan).
     * - Přihlásil se sám (stejné pravidlo jako upozornění, getUpozorneniNaVek(), účastník ho tedy viděl): šéf sekce
     *   dostane e-mail, když o něm ještě neví (jeSefSekceInformovanOMladsimUcastnikovi()). Zapíše se, jen když e-mail
     *   opravdu odešel, jinak mu při dalším přihlášení napíše znovu.
     * - Přihlásil ho jiný (admin, vypravěč v prezenci): ten měl výjimku domluvenou (záměr), e-mail nejde, jen se zapíše.
     * Věk je jen aktivity, na kterou se hlásí (u turnaje první kolo).
     * Přihlášení je v tu chvíli uložené: když se e-mail nepodaří odeslat, nesmí to vypadat, že se nepovedlo přihlásit.
     * Chyba se proto jen zapíše do logu chyb (Vyjimkovac), trigger_error() by ji tam, kde se chyby zobrazují, ukázal
     * místo odpovědi a skript ukončil.
     */
    private function informujSefaSekceOMladsimUcastnikovi(
        Uzivatel $ucastnik,
        Uzivatel $prihlasujici,
        int $idLoguPrihlaseni,
    ): void {
        try {
            $mladsi = $this->getMladsiUcastnik($ucastnik);
            if ($mladsi === null) {
                return;
            }
            if ((int) $prihlasujici->id() !== (int) $ucastnik->id()) {
                $this->zapisSefSekceInformovan($idLoguPrihlaseni, self::SEF_SEKCE_INFORMOVAN_PRIHLASIL_JINY);

                return;
            }
            if ($this->jeSefSekceInformovanOMladsimUcastnikovi($ucastnik)) {
                return;
            }
            if (self::napisSefoviSekceOMladsimUcastnikovi($mladsi)) {
                $this->zapisSefSekceInformovan($idLoguPrihlaseni, self::SEF_SEKCE_INFORMOVAN_EMAILEM);
            }
        } catch (\Throwable $chyba) {
            Vyjimkovac::vytvorZGlobals()->zaloguj(new \RuntimeException(
                "Šéfa sekce se nepodařilo informovat o mladším účastníkovi {$ucastnik->id()} na aktivitě {$this->id()}",
                previous: $chyba,
            ));
        }
    }

    /**
     * Šéf sekce už o účastníkovi na téhle aktivitě ví: od chvíle, kdy ho z ní naposledy odhlásil někdo jiný, byl na ni
     * přihlášený a šéf sekce se o tom dozvěděl (akce_mladsi_ucastnik_sef_informovan: e-mail odešel, nebo ho přihlásil
     * jiný, ten měl výjimku domluvenou).
     * Kdo se sám odhlásí a znovu přihlásí, nic nového nepřináší. Koho odhlásil šéf sekce (nebo kdokoli jiný) a on se
     * přihlásil znovu, o tom šéf sekce dostane nový e-mail. Přihlášení, o kterém se šéf sekce nedozvěděl (e-mail
     * neodešel, štítek věku tehdy aktivita neměla, účastník byl tehdy dost starý), se nepočítá.
     */
    private function jeSefSekceInformovanOMladsimUcastnikovi(Uzivatel $ucastnik): bool
    {
        $informovan = false;
        foreach (dbFetchAll(<<<'SQL'
            SELECT akce_prihlaseni_log.typ,
                   akce_prihlaseni_log.id_zmenil,
                   akce_mladsi_ucastnik_sef_informovan.id_log IS NOT NULL AS sef_sekce_informovan
            FROM akce_prihlaseni_log
            LEFT JOIN akce_mladsi_ucastnik_sef_informovan
                ON akce_mladsi_ucastnik_sef_informovan.id_log = akce_prihlaseni_log.id_log
            WHERE akce_prihlaseni_log.id_akce = $0
              AND akce_prihlaseni_log.id_uzivatele = $1
              AND akce_prihlaseni_log.typ IN ($2)
            ORDER BY akce_prihlaseni_log.id_log
            SQL, [
            0 => $this->id(),
            1 => $ucastnik->id(),
            2 => [AktivitaPrezenceTyp::PRIHLASENI, AktivitaPrezenceTyp::ODHLASENI, AktivitaPrezenceTyp::ODHLASENI_HROMADNE],
        ]) as $zaznam) {
            if ($zaznam['typ'] === AktivitaPrezenceTyp::PRIHLASENI) {
                $informovan = $informovan || (bool) $zaznam['sef_sekce_informovan'];
            } elseif ((int) $zaznam['id_zmenil'] !== (int) $ucastnik->id()) {
                $informovan = false;
            }
        }

        return $informovan;
    }

    private function zapisSefSekceInformovan(int $idLoguPrihlaseni, string $jak): void
    {
        dbQuery(<<<'SQL'
            INSERT INTO akce_mladsi_ucastnik_sef_informovan (id_log, jak) VALUES ($0, $1)
            SQL, [
            0 => $idLoguPrihlaseni,
            1 => $jak,
        ]);
    }

    /**
     * Šéfovi sekce (KontaktSefaLinie) napíše, že se na aktivitu sám přihlásil účastník, kterému v den aktivity ještě
     * nebude její minimální věk. Účastník před přihlášením viděl upozornění, že se mu šéf sekce ozve
     * (getUpozorneniNaVek()).
     *
     * @return bool e-mail odešel; chyba odeslání se vyhodí
     */
    private static function napisSefoviSekceOMladsimUcastnikovi(MladsiUcastnikAktivity $mladsi): bool
    {
        $aktivita = $mladsi->aktivita;
        $ucastnik = $mladsi->ucastnik;

        return (bool) (new EmailoveSablony($aktivita->systemoveNastaveni))
            ->vytvorMail(KodEmailoveSablonyEnum::MLADSI_UCASTNIK_NA_AKTIVITE, [
                'aktivita'        => $aktivita->nazev(),
                'cas'             => $aktivita->denCasSkutecny(),
                'minimalni_vek'   => (string) $mladsi->minimalniVek,
                'vek'             => (string) $mladsi->vek,
                'ucastnik'        => (string) $ucastnik->jmenoNick(),
                'email_ucastnika' => (string) $ucastnik->mail(),
                'vypraveci'       => implode(', ', array_map(
                    static fn(Uzivatel $vypravec) => (string) $vypravec->jmenoNick(),
                    $aktivita->organizatori(),
                )) ?: 'nikdo',
                'odkaz'           => URL_ADMIN . '/aktivity/prihlaseni?typ=' . $aktivita->typId() . '#aktivita-' . $aktivita->id(),
            ])
            ->adresat($aktivita->getKontaktSefaSekce()->getEmail())
            ->odeslat();
    }

    /**
     * Komu napsat o mladším účastníkovi a na koho se má obrátit on: šéf sekce linie aktivity, bez hlavičky linie
     * šéf programu.
     */
    public function getKontaktSefaSekce(): KontaktSefaLinie
    {
        return KontaktSefaLinie::zTypu($this->typId());
    }

    private function zrusPredchoziStornoPoplatek(Uzivatel $uzivatel): void
    {
        dbQuery(
            'DELETE FROM akce_prihlaseni_spec WHERE id_uzivatele=$0 AND id_akce=$1 AND id_stavu_prihlaseni=$2',
            [$uzivatel->id(), $this->id(), StavPrihlaseni::POZDE_ZRUSIL],
        );
    }

    private function zkontrolujKolidujeSAktivitouUzivatele(
        Uzivatel $uzivatel,
        bool     $jenPritomen = false,
        bool     $hlaskyVeTretiOsobe = false,
    ) {
        $kolizniAktivita = $uzivatel->maKoliziSJinouAktivitou($this, null, $jenPritomen);
        if ($kolizniAktivita) {
            throw new \Chyba(
                ($hlaskyVeTretiOsobe
                    ? 'Uživatel ' . $uzivatel->jmenoVolitelnyNick() . ' '
                    : ''
                ) .
                hlaska($hlaskyVeTretiOsobe
                    ? 'maKoliziAktivit'
                    : 'masKoliziAktivit') . ': ' . $kolizniAktivita->nazev(),
            );
        }
    }

    private function zkontrolujKapacitu(
        string $pohlavi = "",
        int $parametry = 0,
    ) {
        if (! (self::IGNOROVAT_LIMIT & $parametry) && ! $this->volnoPro()->proPohlaviJeVolno($pohlavi)) {
            throw new \Chyba(hlaska('plno'));
        }
    }

    private function zkontrolujZeNeniPrihlasenNaJinouAktivituKolaTurnaje(
        Uzivatel $uzivatel,
        int      $parametry = 0,
        bool     $hlaskyVeTretiOsobe = false,
    ) {
        if (self::IGNOROVAT_PRIHLASENI_NA_STEJNE_KOLO & $parametry){
            return;
        }
        if (!$this->jeSoucastiTurnaje()) {
            return;
        }
        $koloTurnaje = $this->turnajKolo();
        $aktivityIds = $this->turnaj()->idAktivitProKola()[$koloTurnaje] ?? [];
        $aktivityIds = array_diff($aktivityIds, [$this->id()]);
        $aktivity = self::zIds($aktivityIds);

        foreach ($aktivity as $aktivita) {
            if ($aktivita->prihlasen($uzivatel)) {
                throw new \Chyba(hlaska($hlaskyVeTretiOsobe
                    ? 'uzJePrihlasen'
                    : 'uzJsiPrihlasen'));
            }
        }
    }

    /**
     * Zkontroluje zda se může přihlásit do týmu, pokud není tým, tak zkontroluje zda může tým založit.
     */
    public function zkontrolujZdaSeMuzePrihlasitDoTymuNaTetoAktivite(
        int      $parametry = 0,
        ?AktivitaTym $tym = null,
    ) {
        if (!$this->tymova() || !$tym) {
            return;
        }

        if (!(self::IGNOROVAT_LIMIT & $parametry)) {
            $tym->zkontrolujVolnouKapacitu();
        }

        if (!(self::IGNOROVAT_ZAMCENI_TYMU & $parametry)) {
            $tym->zkontrolujZeNeniZamceny();
        }
    }

    private function zkontrolujBrigadnickePrihlaseni(
        Uzivatel $uzivatel,
        bool     $hlaskyVeTretiOsobe = false,
    ) {
        if ($this->jeBrigadnicka() && !$uzivatel->jeBrigadnik()) {
            throw new \Chyba(
                'Na tuto aktivitu se může přihlásit pouze brigádník. '
                . ($hlaskyVeTretiOsobe
                    ? ($uzivatel->jmenoVolitelnyNick() . ': ' . hlaska('neniBrigadnik'))
                    : hlaska('nejsiBrigadnik')),
            );
        }
    }

    /** @param Aktivita[] $navazujiciAktivity */
    private function zkontrolujPrihlaseniNavazujicichAktivit(
        Uzivatel $uzivatel,
        Uzivatel $prihlasujici,
        int      $parametry = 0,
        bool     $jenPritomen = false,
        bool     $hlaskyVeTretiOsobe = false,
        ?AktivitaTym $tym = null,
        ?array    $navazujiciAktivity = [],
    ) {
        if ($parametry & self::IGNOROVAT_TURNAJ) {
            return;
        }

        // z této aktivity kontrolujeme celý řetězec dolů
        $parametry |= self::IGNOROVAT_TURNAJ;
        // navázané aktivity nejsou nikdy přihlašovatelné
        $parametry |= self::STAV;

        if ($this->tymova()) {
            // pokud je tymova, pak má tým už zajištěné místa tím že je na aktivitu zapsaný
            $parametry |= self::IGNOROVAT_LIMIT;
        }

        foreach ($navazujiciAktivity as $navazujiciAktivita) {
            try {
                $navazujiciAktivita->zkontrolujZdaSeMuzePrihlasit(
                    $uzivatel,
                    $prihlasujici,
                    $parametry,
                    $jenPritomen,
                    $hlaskyVeTretiOsobe,
                    $tym,
                );
            } catch (\Chyba $chyba) {
                // zaobalit hlášku aby bylo jasné že se jedná o navazující aktivitu a předejít tak zmatení že se člověk nepřihlašuje na tuhle aktivitu
                throw new \Chyba('Nepodařilo se přihlásit na navazující aktivitu s chybou: ' . $chyba->getMessage());
            }
        }
    }

    /** @param AktivitaTym[] $navazujiciAktivity */
    public function zkontrolujZdaSeMuzePrihlasit(
        Uzivatel $uzivatel,
        Uzivatel $prihlasujici,
        int      $parametry = 0,
        bool     $jenPritomen = false,
        bool     $hlaskyVeTretiOsobe = false,
        ?AktivitaTym $tym = null,
        array    $navazujiciAktivity = [],
    ): void {
        if ($parametry & self::IGNOROVAT_KONTROLY) {
            return;
        }

        if ($jenPritomen && $this->dorazilJakoCokoliv($uzivatel)) {
            // na současnou aktivitu už dorazil, takže se vlastně na ní může přihlásit
            return;
        }

        if (!$jenPritomen && $this->prihlasen($uzivatel)) {
            return;
        }

        $this->zkontrolujKolidujeSAktivitouUzivatele($uzivatel, $jenPritomen, $hlaskyVeTretiOsobe);
        $uzivatel->zkontrolujGcPrihlasen($hlaskyVeTretiOsobe);
        $this->zkontrolujKapacitu($uzivatel->pohlavi(), $parametry);
        $this->zkontrolujZeNeniPrihlasenNaJinouAktivituKolaTurnaje($uzivatel, $parametry, $hlaskyVeTretiOsobe);
        $this->zkontrolujZdaSeMuzePrihlasitDoTymuNaTetoAktivite($parametry, $tym);
        $this->zkontrolujBrigadnickePrihlaseni($uzivatel, $hlaskyVeTretiOsobe);

        // todo: Dává to smysl tak tady upravovat parametry ? kdyžuž tak je upravit na začátku funkce pokud možno nebo je odvodit až jsou reálně potřeba. Očekávané chování bych předpokládal, že je takové že jsou aplikované pouze parametry které předám ale tady je upravuju.
        if ($this->probehnuta() && $this->lzeJestePridavatUcastniky($prihlasujici)) {
            // přestože je zamčená nebo dokonce uzavřená, stále ji ještě lze (po nějakou dobu) editovat
            $parametry |= self::ZPETNE;
        }
        if ($prihlasujici->maPravoNaPrihlasovaniNaDosudNeotevrene()) {
            $parametry |= self::NEOTEVRENE;
            $parametry |= self::DOPREDNE;
        }
        if ($prihlasujici->maPravoNaPristupDoPrezence()) {
            // prezenční admin smí posadit účastníky i na dosud nepublikované (NOVA)
            // technické a brigádnické aktivity – výjimku dál zužuje guard v
            // procNeniPrihlasovatelna() na typ()->jeInterni()
            $parametry |= self::INTERNI;
        }

        $prihlasovatelna = $this->prihlasovatelna($parametry);
        if (!$prihlasovatelna) {
            $duvod = '';
            if (self::UKAZAT_DETAILY_CHYBY & $parametry) {
                $duvod = ': ' . $this->procNeniPrihlasovatelna($parametry);
            }
            throw new \Chyba('Aktivita není otevřena pro přihlašování' . $duvod);
        }

        $this->zkontrolujPrihlaseniNavazujicichAktivit(
            $uzivatel,
            $prihlasujici,
            $parametry,
            $jenPritomen,
            $hlaskyVeTretiOsobe,
            $tym,
            $navazujiciAktivity
        );
    }

    /**
     * Maximální počet týmů na aktivitě
     */
    public function tymovaKapacita(): ?int
    {
        if (isset($this->a[Sql::TEAM_KAPACITA])) {
            return (int)$this->a[Sql::TEAM_KAPACITA];
        }

        return null;
    }

    public function zkontrolujZdaSeMuzeOdhlasit(
        Uzivatel $ucastnik,
        Uzivatel $odhlasujici,
    ) {
        if ($this->prihlasen($ucastnik)
            && $this->probehnuta()
            && !$this->ucastniciOdebratelni($odhlasujici)
        ) {
            throw new \Chyba('Aktivita už je uzavřena a nelze z ní odhlašovat.');
        }
    }

    /** Jestli je uživatel  přihlášen na tuto aktivitu */
    public function prihlasen(Uzivatel $u): bool
    {
        return array_key_exists($u->id(), $this->prihlaseniRawArray());
    }

    /** Jestli je uživatel organizátorem / vypravěčem této aktivity */
    public function organizuje(Uzivatel $u): bool
    {
        return in_array($u->id(), $this->dejOrganizatoriIds());
    }

    /**
     * @return bool true, pokud je uživatel přihlášen jako sledující aktivity (ve watchlistu).
     */
    public function prihlasenJakoSledujici(Uzivatel $uzivatel)
    {
        return (bool)dbOneCol("
        SELECT 1
        FROM akce_prihlaseni_spec
        WHERE id_akce=$1 AND id_uzivatele=$2 AND id_stavu_prihlaseni = $3
      ", [$this->id(), $uzivatel->id(), StavPrihlaseni::SLEDUJICI]);
    }

    public function prihlasenOd(Uzivatel $uzivatel): ?\DateTimeImmutable
    {
        return $this->dejPrezenci()->prihlasenOd($uzivatel);
    }

    /**
     * Vrátí pole přihlášených uživatelů na tuto aktivitu.
     * @return array<int, array{id: int, pohlavi: string|null, stav: int|null}>
     * @see prihlaseniRaw
     */
    public function prihlaseniRawArray(): array
    {
        $prihlaseniRaw = trim($this->prihlaseniRaw(), ',');
        if (!isset(self::$prihlaseniRawArrayCache[$prihlaseniRaw])) {
            $prihlaseniArray = explode(',', trim($prihlaseniRaw, ','));
            $prihlaseni = [];

            foreach ($prihlaseniArray as $prihlaseny) {
                if ($prihlaseny === '') {
                    continue;
                }
                if (!preg_match('~^(?<id>\d+)/(?<pohlavi>[mf])?/(?<stav>\d+)?$~', $prihlaseny, $m)) {
                    trigger_error(
                        "Chybný formát přihlášení na aktivitě ID {$this->id()}: '$prihlaseny'",
                        E_USER_WARNING,
                    );
                    continue;
                }
                $id = (int)$m['id'];
                if (isset($prihlaseni[$id])) {
                    trigger_error("Duplicitní přihlášení uživatele ID $id na aktivitu {$this->id()}", E_USER_WARNING);
                    continue;
                }
                $prihlaseni[$id] = [
                    'id'      => $id,
                    'pohlavi' => $m['pohlavi'] ?? null,
                    'stav'    => isset($m['stav'])
                        ? (int)$m['stav']
                        : null,
                ];
            }
            self::$prihlaseniRawArrayCache[$prihlaseniRaw] = $prihlaseni;
        }

        return self::$prihlaseniRawArrayCache[$prihlaseniRaw];
    }

    /**
     * Vrátí serializovaný seznam přihlášených a pokud takový neexistuje, načte
     * ho. Formát seznamu je: ,1204m0,864f2,742f1,...,1001m1, kde čísla jsou id
     * uživatelů, písmena pohlaví a čísla z pohlavím stav přihlášení.
     * @see ucastnici
     */
    private function prihlaseniRaw(): string
    {
        if (!array_key_exists('prihlaseniRaw', $this->a)) {
            if ($this->prednacitat) {
                if (!array_key_exists($this->id(), self::$prihlaseniRawCache)) {
                    // array + array přidá nové záznamy s novými klíči, ale nepřepíše původní
                    self::$prihlaseniRawCache += self::nactiPrihlaseniNaAktivityRaw(
                        Sql::AKCE_SEZNAM_TABULKA . '.' . Sql::ROK . '=' . $this->rok(),
                    );
                }
                self::$prihlaseniRawCache[$this->id()] ??= '';
                $this->a['prihlaseniRaw'] = self::$prihlaseniRawCache[$this->id()];
            } else {
                $this->a['prihlaseniRaw'] = $this->nactiPrihlaseniRaw();
            }
        }

        return (string)$this->a['prihlaseniRaw'];
    }

    private function organizatoriRaw(): string
    {
        return (string)$this->a['organizatori'];
    }

    private static function nactiPrihlaseniNaAktivityRaw(
        string                $where = 'TRUE',
    ): array {
        return dbFetchPairs(<<<SQL
            SELECT akce_seznam.id_akce,
                   CONCAT(
                        ',', -- musí začínat na čárku, aby se dal odlišit začátek ID
                        GROUP_CONCAT(
                            CONCAT(
                                     akce_prihlaseni.id_uzivatele, '/',
                                     COALESCE(uzivatele_hodnoty.pohlavi, ''), '/',
                                     COALESCE(akce_prihlaseni.id_stavu_prihlaseni, '')
                            )
                            ORDER BY (
                                SELECT MAX(kdy)
                                FROM akce_prihlaseni_log
                                WHERE akce_prihlaseni_log.id_akce = akce_prihlaseni.id_akce
                                    AND akce_prihlaseni_log.id_uzivatele = akce_prihlaseni.id_uzivatele
                                GROUP BY akce_prihlaseni_log.id_uzivatele, akce_prihlaseni_log.id_akce
                            ) ASC -- od nejdříve přihlášeného kvůli řazení učastníků v přehledech
                            SEPARATOR ','
                        ),
                        ',' -- musí končit na čárku, aby se dal odlišit konec ID
                    ) AS prihlaseniRaw
            FROM akce_seznam
            LEFT JOIN akce_prihlaseni ON akce_seznam.id_akce = akce_prihlaseni.id_akce
            LEFT JOIN uzivatele_hodnoty ON uzivatele_hodnoty.id_uzivatele = akce_prihlaseni.id_uzivatele
            WHERE {$where}
            GROUP BY akce_seznam.id_akce
            SQL,
        );
    }

    private function nactiPrihlaseniRaw(): string
    {
        return (string)(
            self::nactiPrihlaseniNaAktivityRaw(
                Sql::AKCE_SEZNAM_TABULKA . '.' . Sql::ID_AKCE . "={$this->id()}",
            )[$this->id()]
            ?? ''
        );
    }

    public function pocetPrihlasenych(): int
    {
        return count($this->prihlaseniRawArray());
    }

    /**
     * Počet přihlášených napříč všemi instancemi sdílejícími patri_pod (nebo jen tato aktivita, pokud patri_pod nemá).
     */
    public function pocetPrihlasenychVcetneInstanci(): int
    {
        $patriPod = $this->patriPod();
        if ($patriPod === null) {
            return $this->pocetPrihlasenych();
        }
        return (int)dbOneCol(
            'SELECT COUNT(*) FROM akce_prihlaseni JOIN akce_seznam ON akce_prihlaseni.id_akce = akce_seznam.id_akce WHERE akce_seznam.patri_pod = $1',
            [$patriPod],
        );
    }

    public function pocetPrihlasenychTymu(): int
    {
        return count(AktivitaTym::vsechnyTymyAktivity($this->id()));
    }

    protected function pocetPrihlasenychMuzu(): int
    {
        return $this->pocetPrihlasenehoPohlavi(Pohlavi::MUZ_KOD);
    }

    private function pocetPrihlasenehoPohlavi(
        string                $pocitanePohlavi,
    ): int {
        return count(
            array_filter(
                array_map(static fn(
                    array $prihlaseny,
                ) => $prihlaseny['pohlavi'],
                    $this->prihlaseniRawArray(),
                ),
                static fn(
                    $pohlavi,
                ) => $pohlavi === $pocitanePohlavi,
            ),
        );
    }

    protected function pocetPrihlasenychZen(): int
    {
        return $this->pocetPrihlasenehoPohlavi(Pohlavi::ZENA_KOD);
    }

    /**
     * @see StavPrihlaseni
     * Vrátí stav přihlášení uživatele na aktivitu. Pokud není přihlášen, vrací
     * hodnotu StavPrihlaseni::NEPRIHLASEN.
     */
    public function stavPrihlaseni(
        Uzivatel              $u,
    ): int {
        $prihlaseniRawArray = $this->prihlaseniRawArray();
        $uzivatelPrihlaseni = $prihlaseniRawArray[$u->id()] ?? null;
        if ($uzivatelPrihlaseni !== null && $uzivatelPrihlaseni['stav'] !== null) {
            return $uzivatelPrihlaseni['stav'];
        }

        foreach ($this->seznamUcastniku() as $idStavuPrihlaseni => $ucastniciAktivity) {
            foreach ($ucastniciAktivity as $ucastnikAktivity) {
                if ($ucastnikAktivity->id() === $u->id()) {
                    return $idStavuPrihlaseni;
                }
            }
        }

        return StavPrihlaseni::NEPRIHLASEN;
    }

    /**
     * @return int[]
     */
    public function dejStavyVsechPrihlasenych(): array
    {
        $prihlaseniRawArray = $this->prihlaseniRawArray();

        return array_filter(
            array_map(
                static fn(
                    array $prihlaseny,
                ) => $prihlaseny['stav'],
                $prihlaseniRawArray,
            ),
            static fn(
                $stav,
            ) => $stav !== null,
        );
    }

    public function dorazilJakoCokoliv(Uzivatel $ucastnik): bool
    {
        $stavPrihlaseni = $this->stavPrihlaseni($ucastnik);

        return StavPrihlaseni::dorazilJakoCokoliv($stavPrihlaseni);
    }

    public function dorazilJakoNahradnik(Uzivatel $ucastnik): bool
    {
        return $this->stavPrihlaseni($ucastnik) === StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK;
    }

    public function dorazilJakoPredemPrihlaseny(Uzivatel $ucastnik): bool
    {
        return $this->stavPrihlaseni($ucastnik) === StavPrihlaseni::PRIHLASEN_A_DORAZIL;
    }

    public function nedorazilNeboZrusil(Uzivatel $ucastnik): bool
    {
        $stavPrihlaseni = $this->stavPrihlaseni($ucastnik);

        return StavPrihlaseni::nedorazilNeboZrusil($stavPrihlaseni);
    }

    /** Zdali chceme, aby se na aktivitu bylo možné běžně přihlašovat */
    public function prihlasovatelna(
        int $parametry = 0,
    ) {
        return $this->procNeniPrihlasovatelna($parametry) === '';
    }

    public function prihlasovatelnaProPrihlasujiciho(
        Uzivatel $prihlasujici,
        int $parametry = 0,
    ): bool {
        if ($this->probehnuta() && $this->lzeJestePridavatUcastniky($prihlasujici)) {
            $parametry |= self::ZPETNE;
        }
        if ($prihlasujici->maPravoNaPrihlasovaniNaDosudNeotevrene()) {
            $parametry |= self::NEOTEVRENE;
            $parametry |= self::DOPREDNE;
        }
        if ($prihlasujici->maPravoNaPristupDoPrezence()) {
            // prezenční admin smí posadit účastníky i na dosud nepublikované (NOVA)
            // technické a brigádnické aktivity – výjimku dál zužuje guard v
            // procNeniPrihlasovatelna() na typ()->jeInterni()
            $parametry |= self::INTERNI;
        }

        return $this->prihlasovatelna($parametry);
    }

    private function procNeniPrihlasovatelna(
        int $parametry,
    ): string {
        $dopredne = $parametry & self::DOPREDNE;
        $zpetne = $parametry & self::ZPETNE;
        $neotevrene = $parametry & self::NEOTEVRENE;
        $interni = $parametry & self::INTERNI;
        $ignorovatStav = $parametry & self::STAV;

        if (!( // ← inverze ↓
            $this->systemoveNastaveni->probihaRegistraceAktivit()
            || ($dopredne && pred($this->systemoveNastaveni->prvniVlnaKdy()))
            || ($zpetne && po($this->systemoveNastaveni->prihlasovaniUcastnikuDo()))
        )) {
            return sprintf(
                'Není spuštěna registrace aktivit (začíná %s a končí %s)',
                $this->systemoveNastaveni->prvniVlnaKdy()->formatCasStandard(),
                $this->systemoveNastaveni->prihlasovaniUcastnikuDo()->formatCasStandard(),
            );
        }
        if (
            !$ignorovatStav
            && $this->idStavu() !== StavAktivity::AKTIVOVANA
            && !($neotevrene && in_array($this->idStavu(), [StavAktivity::PRIPRAVENA, StavAktivity::PUBLIKOVANA]))
            && !($interni && $this->idStavu() == StavAktivity::NOVA && $this->typ()->jeInterni())
            && !($zpetne && $this->probehnuta())
        ) {
            return sprintf(
                'Aktivita není ve stavu použitelném pro přihlašování. Je ve stavu "%s" (%d). Povoleno: technické %s, zpětně %s',
                StavAktivity::dejNazev((int)$this->a[Sql::STAV]),
                $this->a[Sql::STAV],
                $interni
                    ? 'ANO'
                    : 'NE',
                $zpetne
                    ? 'ANO'
                    : 'NE',
            );
        }
        if (!$this->a[Sql::ZACATEK]) {
            return 'Aktivitě chybí čas začátku';
        }
        if (!$this->a[Sql::TYP]) {
            return 'Aktivitě chybí typ';
        }

        return '';
    }

    /**
     * @return bool jestli jde aktivitu sledovat (přihlásit se na ni jako sledující)
     */
    public function prihlasovatelnaProSledujici(): bool
    {
        return !$this->tymova() && !$this->jeSoucastiTurnaje();
    }

    /**
     * Vrátí html kód pro přihlášení / odhlášení / informaci o zaplněnosti pro
     * daného uživatele. Pokud není zadán, vrací prázdný řetězec.
     * @todo v rodině instancí maximálně jedno přihlášení?
     * @todo konstanty pro jména POST proměnných? viz prihlasovatkoZpracuj
     */
    public function prihlasovatko(
        Uzivatel $u = null,
                 $parametry = 0,
    ) {
        $out = '';
        if (!$u) {
            $out = $this->formatujDuvodProTesting('Nejsi přihlášený/ná');
        } elseif (!$u->gcPrihlasen()) {
            $out = $this->formatujDuvodProTesting('Nejsi přihlášený/ná na letoční GC');
        } elseif (!$this->prihlasovatelna($parametry)) {
            $out = $this->formatujDuvodProTesting($this->procNeniPrihlasovatelna($parametry));
        } elseif ($this->jeBrigadnicka() && !$u->jeBrigadnik()) {
            $out = $this->formatujDuvodProTesting('Aktivita je brigádnická, ale ty nejsi brigádník');
        } else {
            if (($stav = $this->stavPrihlaseni($u)) > -1 && $stav != StavPrihlaseni::SLEDUJICI) {
                if ($stav == StavPrihlaseni::PRIHLASEN || $parametry & self::ZPETNE) {
                    $out .=
                        '<form method="post" style="display:inline">' .
                        '<input type="hidden" name="odhlasit" value="' . $this->id() . '">' .
                        '<a href="#" onclick="this.parentNode.submit(); return false">' . htmlspecialchars(\t('prihlasovatko.odhlasit')) . '</a>' .
                        '</form>';
                }
                if ($stav == StavPrihlaseni::PRIHLASEN_A_DORAZIL) {
                    $out .= '<em>' . htmlspecialchars(\t('prihlasovatko.ucast')) . '</em>';
                }
                if ($stav == StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK) {
                    $out .= '<em>' . htmlspecialchars(\t('prihlasovatko.jako_nahradnik')) . '</em>';
                }
                if ($stav == StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL) {
                    $out .= '<em>' . htmlspecialchars(\t('prihlasovatko.neucast')) . '</em>';
                }
                if ($stav == StavPrihlaseni::POZDE_ZRUSIL) {
                    $out .= '<em>' . htmlspecialchars(\t('prihlasovatko.pozdni_odhlaseni')) . '</em>';
                }
            } elseif ($u->organizuje($this)) {
                $out = $this->formatujDuvodProTesting('Tuto aktivitu organizuješ');
            } elseif (AktivitaTym::maAktivitaTym($this->id())) {
                $hajeniTymu = htmlspecialchars(\t('prihlasovatko.hajeni_tymu', ['hodin' => AktivitaTym::HAJENI_TEAMU_HODIN]));
                // todo(tym): tady se nedá přihlašovat pomocí nového způsobu
                $out = <<<HTML
<span class="hinted">&#128274;<!--🔒 zámek --><span class="hint">{$hajeniTymu}</span></span>
HTML
                       . $this->formatujDuvodProTesting('Aktivita už je zamknutá');
            } else {
                $volnoPro = $this->volnoPro();
                if ($volnoPro->proPohlaviJeVolno($u->pohlavi())) {
                    $upozorneniNaVek = $this->getUpozorneniNaVek($u);
                    $out             = $upozorneniNaVek !== null
                        ? $this->getPrihlasovatkoSUpozornenimNaVek($upozorneniNaVek)
                        : '<form method="post" style="display:inline">' .
                          '<input type="hidden" name="prihlasit" value="' . $this->id() . '">' .
                          '<a href="#" onclick="this.parentNode.submit(); return false">' . htmlspecialchars(\t('prihlasovatko.prihlasit')) . '</a>' .
                          '</form>';
                } elseif ($volnoPro === VolnoProEnum::JEN_ZENY) {
                    // volno už je jen pro ženy → pro tohoto uživatele (muže) je plno, smí proto sledovat
                    $out = htmlspecialchars(\t('prihlasovatko.jen_zenska_mista')) . $this->prihlasovatkoSledovani($u, ' | ');
                } elseif ($volnoPro === VolnoProEnum::JEN_MUZI) {
                    $out = htmlspecialchars(\t('prihlasovatko.jen_muzska_mista')) . $this->prihlasovatkoSledovani($u, ' | ');
                } else {
                    $out = $this->prihlasovatkoSledovani($u);
                }
            }
        }
        if ($parametry & self::PLUSMINUS_KAZDY) {
            $out .= '&emsp;' . $this->plusminus($u);
        }

        return $out;
    }

    /**
     * Odkaz „přihlásit" pro účastníka mladšího, než je minimální věk aktivity: místo odeslání otevře upozornění
     * (Preact, UpozorneniNaVekModal), formulář odešle až potvrzení. Než se Preact načte, poslouží confirm().
     * Scroll stránky (zachovej-scroll.js) se uloží až s potvrzením, kdo upozornění zavře, na stránce zůstává.
     *
     * @param array{nadpis: string, text: string, kontakt: string} $upozorneniNaVek z getUpozorneniNaVek()
     */
    private function getPrihlasovatkoSUpozornenimNaVek(array $upozorneniNaVek): string
    {
        $nadpis     = htmlspecialchars($upozorneniNaVek['nadpis'], ENT_QUOTES);
        $upozorneni = htmlspecialchars($upozorneniNaVek['text'], ENT_QUOTES);
        $kontakt    = htmlspecialchars($upozorneniNaVek['kontakt'], ENT_QUOTES);
        $onclick    = htmlspecialchars(
            'var formular = this.parentNode, otevri = window.preactMost && window.preactMost.upozorneniNaVek && window.preactMost.upozorneniNaVek.otevri;'
            . ' var prihlas = function () { if (window.zachovejScrollUloz) { zachovejScrollUloz(null); } formular.submit(); };'
            . ' if (otevri) { otevri({ nadpis: formular.dataset.nadpis, text: formular.dataset.upozorneni, kontakt: formular.dataset.kontakt }, prihlas); }'
            . ' else if (confirm(formular.dataset.nadpis + "\n\n" + formular.dataset.upozorneni)) { prihlas(); }'
            . ' return false',
            ENT_QUOTES,
        );

        // bez zalomení řádků, mezera mezi prvky by se v textu karty ukázala
        return '<form method="post" style="display:inline"'
               . " data-nadpis=\"{$nadpis}\" data-upozorneni=\"{$upozorneni}\" data-kontakt=\"{$kontakt}\">"
               . '<input type="hidden" name="prihlasit" value="' . $this->id() . '">'
               . "<a href=\"#\" onclick=\"{$onclick}\">" . htmlspecialchars(\t('prihlasovatko.prihlasit')) . '</a>'
               . '</form>';
    }

    /**
     * Tlačítko týmové aktivity na stránkách linií: otevře nastavení týmu v Preactu (NastaveniTymuModal), kde se tým
     * zakládá i kde se k němu přidává. Kdo na aktivitě ještě není a nebude mu v den aktivity její minimální věk,
     * dostane napřed upozornění (getUpozorneniNaVek()), nastavení týmu se otevře až po potvrzení.
     * Bez Preactu tlačítko nefunguje vůbec, záložní confirm() tu proto není.
     */
    public function getPrihlasovatkoTymu(Uzivatel $u): string
    {
        $prihlasen  = $this->prihlasen($u);
        $otevriTym  = 'window.preactMost.prihlaseniTymu.otevri('
                      . $this->id() . ', ' . json_encode($this->nazev(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . ')';
        $upozorneni = $prihlasen
            ? null
            : $this->getUpozorneniNaVek($u);
        $onclick    = $upozorneni === null
            ? $otevriTym
            : 'window.preactMost.upozorneniNaVek.otevri('
              . json_encode($upozorneni, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
              . ", function () { {$otevriTym}; })";
        $popisek    = $prihlasen
            ? \t('aktivity.nastaveni_tymu')
            : \t('aktivity.prihlasit_tym');

        return '<button onclick="' . htmlspecialchars($onclick, ENT_QUOTES) . '">' . htmlspecialchars($popisek) . '</button>';
    }

    /**
     * Odkaz „sledovat" / „zrušit sledování" pro uživatele, pro kterého je aktivita plná.
     * Vrátí prázdný řetězec, pokud aktivitu nelze sledovat (týmová, součást turnaje).
     * $prefix se vloží před odkaz jen když nějaký odkaz vznikne (oddělovač od textu „pouze … místa").
     */
    private function prihlasovatkoSledovani(Uzivatel $u, string $prefix = ''): string
    {
        if (!$this->prihlasovatelnaProSledujici()) {
            return '';
        }
        if ($u->prihlasenJakoSledujici($this)) {
            $formular =
                '<form method="post" style="display:inline">' .
                '<input type="hidden" name="odhlasSledujiciho" value="' . $this->id() . '">' .
                '<a href="#" onclick="this.parentNode.submit(); return false">' . htmlspecialchars(\t('prihlasovatko.zrusit_sledovani')) . '</a>' .
                '</form>';
        } else {
            $formular =
                '<form method="post" style="display:inline">' .
                '<input type="hidden" name="prihlasSledujiciho" value="' . $this->id() . '">' .
                '<a href="#" onclick="this.parentNode.submit(); return false">' . htmlspecialchars(\t('prihlasovatko.sledovat')) . '</a>' .
                '</form>';
        }

        return $prefix . $formular;
    }

    public function formatujDuvodProTesting(string $duvod): string
    {
        return (defined('TESTING') && TESTING)
               || $this->systemoveNastaveni->jsmeNaLocale()
               || $this->systemoveNastaveni->jsmeNaBete()
            ? '<span class="hinted">🙋<span class="hint"><em>(toto se ukazuje pouze na testu)</em><br>' . $duvod . ' </span></span>'
            : '';
    }

    /** Zpracuje post data z přihlašovátka. Pokud došlo ke změně, vyvolá reload pokud není vypnutý */
    public static function prihlasovatkoZpracuj(
        ?Uzivatel $u,
        ?Uzivatel $prihlasujici,
                  $parametry = 0,
    ) {
        if (static::prihlasovatkoZpracujBezBack($u, $prihlasujici, $parametry)) {
            back();
        }
    }

    /** Zpracuje post data z přihlašovátka. Vrátí jestli došlo ke změně */
    public static function prihlasovatkoZpracujBezBack(
        ?Uzivatel $u,
        ?Uzivatel $prihlasujici,
                  $parametry = 0,
    ) {
        if ($u) {
            $prihlasujici = $prihlasujici ?? $u;
            if (post('prihlasit')) {
                $aktivita = self::zId(post('prihlasit'));
                $tym = null;
                $tymId = +post("tymId");
                $tymKod = +post("tymKod");

                if ($tymId) {
                    $tym = AktivitaTym::najdi($tymId);
                } elseif ($tymKod) {
                    // pokud je tymKod a kód nenáleží žádnému týmu na aktivitě, tak ihned sletí
                    $tym = AktivitaTym::najdiPodleKodu($aktivita->id(), $tymKod);
                }

                if ($aktivita) {
                    $aktivita->prihlas($u, $prihlasujici, $parametry, tym: $tym);
                }

                return true;
            }
            if (post('odhlasit')) {
                $bezPokut = ($parametry & self::ZPETNE)
                    ? self::BEZ_POKUT
                    // v případě zpětných změn bez pokut
                    : 0;
                $aktivita = self::zId(post('odhlasit'));
                if ($aktivita) {
                    $aktivita->odhlas(
                        $u,
                        $prihlasujici,
                        $u?->id() === $prihlasujici?->id()
                            ? 'rucne-vlastni-odhlaseni'
                            : 'rucni-odhlaseni-adminem',
                        $bezPokut,
                    );
                }

                return true;
            }
            if (post('prihlasSledujiciho')) {
                $aktivita = self::zId(post('prihlasSledujiciho'));
                if ($aktivita) {
                    $aktivita->prihlasSledujiciho($u, $prihlasujici);
                }

                return true;
            }
            if (post('odhlasSledujiciho')) {
                $aktivita = self::zId(post('odhlasSledujiciho'));
                if ($aktivita) {
                    $aktivita->odhlasSledujiciho($u, $prihlasujici);
                }

                return true;
            }
        }
        if ($parametry & self::PLUSMINUS_KAZDY) {
            self::plusminusZpracuj();

            return false;
        }

        return false;
    }

    /**
     * Přihlásí uživatele jako sledujícího (watchlist)
     */
    public function prihlasSledujiciho(
        Uzivatel  $u,
        ?Uzivatel $prihlasujici,
    ) {
        // Aktivita musí jít sledovat
        if (!$this->prihlasovatelnaProSledujici()) {
            throw new \Chyba('Na aktivitu se nelze přihlašovat jako sledující.');
        }
        // Uživatel nesmí být na aktivitu přihlášen ani ji už sledovat
        if ($this->prihlasen($u) || $this->prihlasenJakoSledujici($u)) {
            return;
        }
        // Uživatel nesmí mít ve stejný slot jinou přihlášenou aktivitu
        if ($kolizniAktivita = $u->maKoliziSJinouAktivitouVCase($this->zacatek(), $this->konec())) {
            throw new ChybaKolizeAktivit(hlaska('masKoliziAktivit') . ': ' . $kolizniAktivita->nazev());
        }
        // Uživatel musí být přihlášen na GameCon
        if (!$u->gcPrihlasen()) {
            throw new \Chyba(hlaska('nejsiPrihlasenNaGc'));
        }

        // Uložení přihlášení do DB
        dbQuery("INSERT INTO akce_prihlaseni_spec SET id_uzivatele=$0, id_akce=$1, id_stavu_prihlaseni=$2", [$u->id(), $this->id(), StavPrihlaseni::SLEDUJICI]);
        $this->dejPrezenci()->zalogujZeSePrihlasilJakoSledujici($u, $prihlasujici);
        $this->refresh();
    }

    public function publikuj()
    {
        $this->zmenStav(StavAktivity::PUBLIKOVANA);
    }

    private function zmenStav(int $novyStav): void
    {
        if (!StavAktivity::jeZnamy($novyStav)) {
            throw new \LogicException("Neznámý stav aktivity '$novyStav'");
        }
        // se zápisem do akce_stavy_log jako zamčení a uzavření: podle logu se pozná, že aktivita byla veřejná
        // (archiv přednášek, hodinový cron zamyká i nezveřejněné), a online prezence z něj čte změny stavu
        $this->zmenStavNa($novyStav);
    }

    /** Nastaví aktivitu jako "připravena pro aktivaci" */
    public function priprav()
    {
        $this->zmenStav(StavAktivity::PRIPRAVENA);
    }

    public function probehnuta(): bool
    {
        return in_array($this->a[Sql::STAV], StavAktivity::probehnuteStavy());
    }

    public function bezpecneEditovatelna(): bool
    {
        return in_array($this->idStavu(), [StavAktivity::NOVA, StavAktivity::PUBLIKOVANA, StavAktivity::PRIPRAVENA], true);
    }

    public function stav(): StavAktivity
    {
        if (is_numeric($this->stav)) {
            $this->prednactiN1([
                'atribut' => 'stav',
                'cil'     => StavAktivity::class,
            ]);
        }

        return $this->stav;
    }

    public function idStavu(): ?int
    {
        $idStavu = $this->a[ActivitiesImportSqlColumn::STAV];

        return $idStavu !== null
            ? (int)$idStavu
            : null;
    }

    /**
     * Vrací surový databázový řádek, nepoužívat (pouze pro debug a zpětnou kompatibilitu, postupně odstranit).
     */
    public function rawDb(array $values = null): array
    {
        if ($values !== null) {
            $this->a = [...$this->a, ...$values];
        }

        return $this->a;
    }

    /** Aktualizuje stav aktivity podle databáze */
    public function refresh(): void
    {
        $id = $this->id();
        $this->reset();
        $this->a = self::zId($id)->a;
    }

    private function reset(): void
    {
        $this->a = [];
        $this->idHlavniAktivityCache = null;
        $this->prezence = null;
        $this->seznamUcastniku = null;
        $this->organizatoriIds = null;
        $this->tagy = null;
    }

    /**
     * Smaže aktivitu z DB
     */
    public function smaz(Uzivatel $mazajici)
    {
        // Odhlášení přihlášených uvolní jejich kostýmy. E-mail o tom odejde až po commitu: ne o rezervaci, kterou
        // rollback vrátí, a výpadek pošty smazání neshodí.
        PujcovnaKostymu::sOznamenimUvolneniPoZmene(fn () => $this->smazZDatabaze($mazajici));

        $this->touchDirtyFlag(ProgramStaticFileType::AKTIVITY);
        $this->touchDirtyFlag(ProgramStaticFileType::POPISY);
        $this->touchDirtyFlag(ProgramStaticFileType::OBSAZENOSTI);

        // invalidace aktuální instance
        $this->reset();
    }

    private function smazZDatabaze(Uzivatel $mazajici): void
    {
        dbBegin();
        try {
            foreach ($this->prihlaseni() as $u) {
                $this->odhlas(
                    $u,
                    $mazajici,
                    'smazani-aktivity',
                    self::BEZ_POKUT | self::NEPOSILAT_MAILY_SLEDUJICIM,
                );
            }
            $idInstance = $this->patriPod();
            $idNoveMaterskeAktivity = null;
            if ($idInstance) {
                $materskaProInstanciId = dbOneCol('SELECT id_instance FROM akce_instance WHERE id_hlavni_akce = $1', [$this->id()]);
                if ($materskaProInstanciId && (int)$materskaProInstanciId !== (int)$idInstance) {
                    throw new \RuntimeException(sprintf('Aktivita s ID %d tvrdí, že patří pod instanci %d, ale patří pod %d', $this->id(), $idInstance, $materskaProInstanciId));
                }
                $zbyde = (int)dbOneCol(
                    'SELECT COUNT(*) AS zbyde FROM akce_seznam WHERE id_akce != $1 AND patri_pod = $2',
                    [$this->id(), $idInstance],
                );
                if ($materskaProInstanciId) {
                    $idNoveMaterskeAktivity = dbOneCol(
                        'SELECT MIN(id_akce) AS idNoveMaterskeAktivity FROM akce_seznam WHERE id_akce != $1 AND patri_pod = $2',
                        [$this->id(), $materskaProInstanciId],
                    );
                }
                // nezbyde žádná, nebo jen jediná instance, zrušit instanci
                if ($zbyde <= 1) {
                    dbQuery('UPDATE akce_seznam SET patri_pod = NULL WHERE patri_pod = ' . $idInstance);
                    dbQuery('DELETE FROM akce_instance WHERE id_instance = ' . $idInstance);
                } elseif ($idNoveMaterskeAktivity) {
                    dbQuery('UPDATE akce_instance SET id_hlavni_akce = $1 WHERE id_instance = $2', [$idNoveMaterskeAktivity, $idInstance]);
                }
            }

            dbQuery('DELETE FROM akce_prihlaseni_spec WHERE id_akce = $1 AND id_stavu_prihlaseni = $2', [$this->id(), StavPrihlaseni::SLEDUJICI]);
            dbQuery('DELETE FROM akce_organizatori WHERE id_akce = $1', [$this->id()]);
            dbQuery('DELETE FROM akce_seznam WHERE id_akce = $1', [$this->id()]); // posledni kvuli SQL cizim klicum a cascade

            if ($idNoveMaterskeAktivity) {
                // zrušená aktivita byla mateřskou => je potřeba uložit url a popisek do nové instance (až po smazání původní mateřské aktivity kvůli unikátnímu klíči)
                dbQuery(
                    'UPDATE akce_seznam SET url_akce = $1, popis = $2, vybaveni = $3 WHERE id_akce = $4',
                    [$this->a[Sql::URL_AKCE], $this->a[Sql::POPIS], $this->a[Sql::VYBAVENI], $idNoveMaterskeAktivity],
                );
            }

            dbCommit();
        } catch (\Throwable $e) {
            dbRollback();
            throw $e;
        }
    }

    /**
     * České názvy štítků. Jsou to i klíče (editor aktivity, import a export, kopie aktivity),
     * čtenáři webu patří {@see getNazvyTaguVJazyce()}.
     *
     * @return string[]
     */
    public function tagy(): array
    {
        return array_map(static fn(
            Tag $tag,
        ) => $tag->nazev(), $this->getObjektyTagu());
    }

    /**
     * Názvy štítků pro čtenáře v jazyce stránky (nebo v předaném), bez anglického názvu české.
     *
     * @return string[]
     */
    public function getNazvyTaguVJazyce(?Jazyk $jazyk = null): array
    {
        return array_map(static fn(
            Tag $tag,
        ) => $tag->getNazevVJazyce($jazyk), $this->getObjektyTagu());
    }

    /**
     * @return Tag[] seřazené jako tagyId(), tedy podle pořadí kategorie a názvu
     */
    private function getObjektyTagu(): array
    {
        if ($this->tagy === null) {
            $this->prednactiTagy();
        }
        // aktivita mimo kolekci (prázdná kolekce)
        $this->tagy ??= Tag::zIds($this->tagyId());

        return $this->tagy;
    }

    /**
     * Štítky všech aktivit kolekce jedním dotazem: program i stránky linií se ptají na štítky (a minimální věk)
     * u každé aktivity. Na rozdíl od přihlášek (prednacitat) vždy, štítků je pár set a dotaz stojí pár milisekund,
     * kdežto přihlášky celého ročníku by malou stránku linie zpomalily.
     */
    private function prednactiTagy(): void
    {
        $kolekce     = $this->kolekce();
        $tagyPodleId = [];
        foreach (Tag::zIds(array_values(array_unique(array_merge(
            ...array_map(static fn(self $aktivita) => $aktivita->tagyId(), array_values($kolekce)),
        )))) as $tag) {
            $tagyPodleId[$tag->id()] = $tag;
        }
        foreach ($kolekce as $aktivita) {
            $aktivita->tagy ??= array_values(array_filter(array_map(
                static fn(int $idTagu) => $tagyPodleId[$idTagu] ?? null,
                $aktivita->tagyId(),
            )));
        }
    }

    /**
     * @return int[]
     */
    public function tagyId(): array
    {
        return $this->parseIds($this->a['ids_tagu'] ?? '');
    }

    /**
     * Minimální věk hráčů ze štítku „Věk: 15+“, null když aktivita takový štítek nemá.
     */
    public function getMinimalniVek(): ?int
    {
        $veky = array_filter(
            array_map(
                static fn(Tag $tag) => $tag->getMinimalniVek(),
                $this->getObjektyTagu(),
            ),
            static fn(?int $vek) => $vek !== null,
        );

        return $veky !== []
            ? max($veky)
            : null;
    }

    /**
     * Minimální věk aktivity, když ho účastníkovi v den aktivity ještě nebude, jinak null.
     * Přihlášení to nebrání (záměr): účastníka se před přihlášením upozorní a šéf sekce dostane e-mail.
     * Upozorňuje se jen ten, kdo se hlásí sám: kdo ho přihlašuje z adminu, má výjimku domluvenou (záměr).
     * Bez $prihlasujiciho (výpisy v adminu, report) se ptá jen na věk.
     * Bez skutečného data narození (rychloregistrace má místo něj den registrace) nebo bez začátku aktivity
     * (na tu se přihlásit nedá) nevíme, takže null.
     */
    public function getNesplnenyMinimalniVek(Uzivatel $ucastnik, ?Uzivatel $prihlasujici = null): ?int
    {
        if ($prihlasujici !== null && (int) $prihlasujici->id() !== (int) $ucastnik->id()) {
            return null;
        }
        $zacatek = $this->zacatek();
        // štítky až nakonec, jsou z nich jediný dotaz
        if ($zacatek === null || !$ucastnik->isDatumNarozeniSkutecne()) {
            return null;
        }
        $minimalniVek = $this->getMinimalniVek();
        if ($minimalniVek === null) {
            return null;
        }
        $vek = $ucastnik->vekKDatu($zacatek);

        return $vek !== null && $vek < $minimalniVek
            ? $minimalniVek
            : null;
    }

    /**
     * Upozornění před přihlášením, když účastníkovi v den aktivity ještě nebude její minimální věk
     * (getNesplnenyMinimalniVek()), jinak null. U turnaje podle aktivity, na kterou se hlásí (první kolo), na věk
     * dalších kol, na která ho přihlášení přihlásí také, se neupozorňuje (záměr, stačí první kolo). Jediný zdroj
     * textu: dialog v Preactu (UpozorneniNaVekModal) ho dostane z API programu (getUpozorneniNaVekProPrihlasovatko())
     * nebo ze stránky linie, stejný text ukáže i záložní confirm(). Je v jazyce požadavku (katalog
     * `aktivity.upozorneni_na_vek.*`), pod /en/ i z /en/api/ tedy anglicky, v adminu česky.
     * Přihlásit se smí, šéf sekce o tom ale dostane e-mail (napisSefoviSekceOMladsimUcastnikovi()) a ozve se mu.
     *
     * @return array{nadpis: string, text: string, kontakt: string}|null kontakt je e-mail šéfa sekce, který je v textu
     *                                                                     a dialog z něj udělá odkaz
     */
    public function getUpozorneniNaVek(Uzivatel $ucastnik, ?Uzivatel $prihlasujici = null): ?array
    {
        $mladsi = $this->getMladsiUcastnik($ucastnik, $prihlasujici);
        if ($mladsi === null) {
            return null;
        }
        $kontakt = $this->getKontaktSefaSekce();

        // věk jako řetězec, ICU by číslo formátovalo
        return [
            'nadpis'  => \t('aktivity.upozorneni_na_vek.nadpis', [
                'nazev' => $this->nazev(),
                'vek'   => (string) $mladsi->minimalniVek,
            ]),
            'text'    => \t('aktivity.upozorneni_na_vek.text', [
                'vek'   => (string) $mladsi->minimalniVek,
                'kdo'   => $kontakt->getKdo(),
                'email' => $kontakt->getEmail(),
            ]),
            'kontakt' => $kontakt->getEmail(),
        ];
    }

    /**
     * Upozornění na věk do API programu (aktivityUzivatel.php i odpověď na přihlášení či odhlášení aktivitaAkce.php),
     * jen kde Přihlašovátko.tsx nabídne přihlášení: přihlašovatelná, účastník ji nevede a není na ní (nanejvýš ji
     * sleduje). Jinde null, minulé ročníky tak štítky vůbec nenačtou.
     *
     * @param Uzivatel $prihlasujici přihlášený uživatel, v adminu za účastníka (pracovní uživatel) přihlašuje on
     *
     * @return array{nadpis: string, text: string, kontakt: string}|null
     */
    public function getUpozorneniNaVekProPrihlasovatko(Uzivatel $ucastnik, Uzivatel $prihlasujici): ?array
    {
        if (!in_array($this->stavPrihlaseni($ucastnik), [StavPrihlaseni::NEPRIHLASEN, StavPrihlaseni::SLEDUJICI], true)
            || $this->organizuje($ucastnik)
            || !$this->prihlasovatelnaProPrihlasujiciho($prihlasujici)
        ) {
            return null;
        }

        return $this->getUpozorneniNaVek($ucastnik, $prihlasujici);
    }

    /**
     * Účastník s věkem v den aktivity, když mu ještě nebude minimální věk aktivity (getNesplnenyMinimalniVek()), jinak
     * null. Bez $prihlasujiciho (výpisy v adminu, report) se ptá jen na věk.
     */
    public function getMladsiUcastnik(Uzivatel $ucastnik, ?Uzivatel $prihlasujici = null): ?MladsiUcastnikAktivity
    {
        $minimalniVek = $this->getNesplnenyMinimalniVek($ucastnik, $prihlasujici);

        return $minimalniVek === null
            ? null
            : new MladsiUcastnikAktivity(
                aktivita: $this,
                ucastnik: $ucastnik,
                vek: (int) $ucastnik->vekKDatu($this->zacatek()),
                minimalniVek: $minimalniVek,
            );
    }

    public function nastavTagy(array $tagy)
    {
        // nastavit tagy aktivitám
        $idInstanci = $this->idInstanci();
        $idInstanciSql = dbQa($idInstanci);
        dbQuery("DELETE FROM akce_sjednocene_tagy WHERE id_akce IN ($idInstanciSql)");
        if ($tagy) {
            $tagySql = dbQa($tagy);
            dbQuery(<<<SQL
INSERT INTO akce_sjednocene_tagy(id_akce, id_tagu)
SELECT akce_seznam.id_akce, sjednocene_tagy.id
FROM akce_seznam
JOIN sjednocene_tagy ON sjednocene_tagy.nazev IN ($tagySql)
AND akce_seznam.id_akce IN ($idInstanciSql)
SQL,
            );
        }

        $this->otoc();
    }

    public function nastavTagyPodleIds(array $tagIds): void
    {
        // nastavit tagy aktivitám
        foreach ($this->instance() as $aktivita) {
            dbQuery('DELETE FROM akce_sjednocene_tagy WHERE id_akce = $1', [$aktivita->id()]);
            if ($tagIds) {
                dbQuery(
                    'INSERT INTO akce_sjednocene_tagy(id_akce, id_tagu) SELECT $0, id FROM sjednocene_tagy WHERE id IN ($1)',
                    [
                        0 => $aktivita->id(),
                        1 => $tagIds,
                    ],
                );
            }
        }

        $this->otoc();
    }

    public function tymMaxKapacita(): ?int
    {
        return (string)$this->a[Sql::TEAM_MAX] !== ''
            ? (int)$this->a[Sql::TEAM_MAX]
            : null;
    }

    public function tymMinKapacita(): ?int
    {
        return (string)$this->a[Sql::TEAM_MIN] !== ''
            ? (int)$this->a[Sql::TEAM_MIN]
            : null;
    }

    /**
     * Je aktivita týmová?
     */
    public function tymova(): bool
    {
        return (bool)$this->a[Sql::TEAMOVA];
    }

    public function typ(): TypAktivity
    {
        if (!$this->typ && !is_numeric($this->typ)) {
            trigger_error("Aktivita '{$this->id()}' nemá typ", E_USER_WARNING);

            $this->typ = TypAktivity::zId(TypAktivity::SYSTEMOVA);
        }
        if (is_numeric($this->typ)) {
            $typId = $this->typ;
            $this->prednactiN1([
                'atribut' => Sql::TYP,
                'cil'     => TypAktivity::class,
            ]);
            if ($this->typ === null) {
                throw new \RuntimeException("Aktivita '{$this->id()}' má typ ID '{$typId}', který ale v DB není.");
            }
        }

        return $this->typ;
    }

    public function typId(): int
    {
        // todo: tohle je trochu naruby. Víme typId bez vytvoření dotazu do db, takže bychom neměli potřebovat celý typ abychom zjistili jeho id které dávno známe
        return $this->typ()->id();
    }

    public function jeBrigadnicka(): bool
    {
        return $this->typ()->jeBrigadnicka();
    }

    /**
     * Vrátí pole s přihlášenými účastníky, včetně náhradníků
     * @return Uzivatel[]
     */
    public function prihlaseni(): array
    {
        $ids = array_keys($this->prihlaseniRawArray());
        $uzivatele = Uzivatel::zIds($ids);
        usort($uzivatele, static function (
            Uzivatel $nejakyUzivatel,
            Uzivatel $jinyUzivatel,
        ) use
        (
            $ids,
        ) {
            /**
             * Chceme zachovat původní pořadí přihlášených. ids byly seřazeny, ale @see Uzivatel::zIds
             * nám to rozhodilo.
             */
            return array_search($nejakyUzivatel->id(), $ids, false) <=> array_search($jinyUzivatel->id(), $ids, false);
        });

        return $uzivatele;
    }

    /**
     * @return array<int>
     */
    private function parseIds(string $imploded): array
    {
        return array_map(
            'intval',
            array_filter(
                array_map('trim', explode(',', $imploded)),
            ),
        );
    }

    /**
     * @return Uzivatel[]
     */
    public function dorazili(): array
    {
        return array_filter($this->prihlaseni(), function (
            Uzivatel $prihlaseny,
        ) {
            return $this->dorazilJakoCokoliv($prihlaseny);
        });
    }

    /**
     * @return string absolutní url k anotaci aktivity na webu
     */
    public function url(): string
    {
        static $typy;
        if (!$typy) {
            $o = dbQuery('SELECT id_typu, url_typu_mn FROM akce_typy');
            while ($r = mysqli_fetch_row($o)) {
                $typy[$r[0]] = $r[1];
            }
        }

        return URL_WEBU . '/' . $typy[$this->a[Sql::TYP]] . '#' . $this->a[Sql::URL_AKCE];
    }

    /**
     * @return string část url identifikující aktivitu (unikátní v dané linii)
     */
    public function urlId()
    {
        return $this->a[Sql::URL_AKCE];
    }

    /** Vrátí, jestli aktivita bude aktivována v budoucnu, později než v další vlně */
    public function vBudoucnu(): bool
    {
        return $this->a[Sql::STAV] == StavAktivity::PUBLIKOVANA;
    }

    /** Vrátí, jestli aktivita bude aktivována v další vlně */
    public function vDalsiVlne(): bool
    {
        return $this->a[Sql::STAV] == StavAktivity::PRIPRAVENA
               || (!$this->systemoveNastaveni->probihaRegistraceAktivit()
                   && $this->a[Sql::STAV] == StavAktivity::AKTIVOVANA
               );
    }

    /** Vrátí typ volných míst na aktivitě */
    public function volnoPro(): VolnoProEnum
    {
        $prihlasenoMuzu = $this->pocetPrihlasenychMuzu();
        $prihlasenoZen = $this->pocetPrihlasenychZen();
        $unisexKapacita = $this->a[Sql::KAPACITA];
        $kapacitaMuzu = $this->a[Sql::KAPACITA_M];
        $kapacitaZen = $this->a[Sql::KAPACITA_F];
        if (($unisexKapacita + $kapacitaMuzu + $kapacitaZen) <= 0) {
            return VolnoProEnum::PRO_VSECHNY; // aktivita bez omezení
        }
        if ($prihlasenoMuzu + $prihlasenoZen >= $unisexKapacita + $kapacitaMuzu + $kapacitaZen) {
            return VolnoProEnum::PLNO; // beznadějně plno
        }
        if ($prihlasenoMuzu >= $unisexKapacita + $kapacitaMuzu) {
            return VolnoProEnum::JEN_ZENY; // muži zabrali všechna univerzální i mužská místa
        }
        if ($prihlasenoZen >= $unisexKapacita + $kapacitaZen) {
            return VolnoProEnum::JEN_MUZI; // ženy zabraly všechna univerzální i ženská místa
        }

        // else
        return VolnoProEnum::PRO_VSECHNY; // je volno a žádné pohlaví nevyžralo limit míst
    }

    /**
     * Dá se na aktivitu přihlásit a zbývá na ní místo, viz isVolno().
     */
    public function isVolnoKPrihlaseni(?Uzivatel $uzivatel = null): bool
    {
        return $this->prihlasovatelna() && $this->isVolno($uzivatel);
    }

    /**
     * Zbývá na aktivitě místo, ať se na ni zrovna dá přihlásit, nebo ne (mimo registraci, proběhlá). S uživatelem
     * se počítají jen místa pro jeho pohlaví, bez něj stačí místo pro kohokoli. Týmová aktivita se plní po týmech,
     * stejně jako v obsazenostHtml().
     */
    public function isVolno(?Uzivatel $uzivatel = null): bool
    {
        if ($this->tymova() && $this->tymovaKapacita() !== null) {
            return $this->pocetPrihlasenychTymu() < $this->tymovaKapacita();
        }
        $volnoPro = $this->volnoPro();

        return $uzivatel
            ? $volnoPro->proPohlaviJeVolno($uzivatel->pohlavi())
            : $volnoPro !== VolnoProEnum::PLNO;
    }

    public function getKapacitaUnisex(): int
    {
        return (int)$this->a[Sql::KAPACITA];
    }

    public function getKapacitaMuzu(): int
    {
        return (int)$this->a[Sql::KAPACITA_M];
    }

    public function getKapacitaZen(): int
    {
        return (int)$this->a[Sql::KAPACITA_F];
    }

    /**
     * Jestli má uživatel aktivitu vidět (případně jestli má být vidět veřejně,
     * pokud $u == null).
     */
    public function viditelnaPro(
        ?Uzivatel $uzivatel,
    ) {
        return (
            (in_array($this->a[Sql::STAV], StavAktivity::bezneViditelneStavy(), false) // podle stavu je aktivita viditelná
            && !(TypAktivity::jeInterniDleId($this->a[Sql::TYP]) && $this->probehnuta()) // ale skrýt technické a brigádnické proběhnuté
            )
            || ($uzivatel && ($this->prihlasen($uzivatel) || $this->organizuje($uzivatel) || $uzivatel->jeOrganizator()))
            // prezenční admin vidí skryté (NOVA) technické/brigádnické aktivity, aby na ně
            // mohl posadit účastníky – shodné zúžení jako enrollment guard v procNeniPrihlasovatelna().
            // Záměrně NE ostatní neveřejné aktivity (jiný stav/typ), na ty přihlašovat nesmí.
            || ($uzivatel
                && $uzivatel->maPravoNaPristupDoPrezence()
                && $this->a[Sql::STAV] == StavAktivity::NOVA
                && TypAktivity::jeInterniDleId($this->a[Sql::TYP]))
        );
    }

    /**
     * @return string text s informací o extra vybavení pro tuto aktivitu
     */
    public function vybaveni()
    {
        if ($this->a[Sql::PATRI_POD]) {
            return dbOneCol('SELECT MAX(vybaveni) FROM akce_seznam WHERE patri_pod = $1', [$this->a[Sql::PATRI_POD]]);
        }

        return dbOneCol('SELECT vybaveni FROM akce_seznam WHERE id_akce = $1', [$this->id()]);
    }

    /**
     * Pozor! Toto neplatí pro online prezenci, kde se ručně přidaní účastníci rovnou označují jako "Dorazil náhradník"
     * a proto se ihned do tabulky akce_prihlaseni přidá záznam se stavem DORAZIL_JAKO_NAHRADNIK Pro online prezenci to
     * znamená jen "někdo už dorazil".
     *
     * Má aktivita vyplněnou prezenci?
     * (aktivity s 0 lidmi jsou považovány za nevyplněné vždycky)
     */
    public function nekdoUzDorazil()
    {
        return StavPrihlaseni::PRIHLASEN < dbOneCol('SELECT MAX(id_stavu_prihlaseni) FROM akce_prihlaseni WHERE id_akce = ' . $this->id());
    }

    /**
     * Vrátí DateTime objekt začátku aktivity
     * @return DateTimeCz|null
     */
    public function zacatek(): ?DateTimeCz
    {
        if ($this->a[Sql::ZACATEK] && is_string($this->a[Sql::ZACATEK])) {
            $this->a[Sql::ZACATEK] = new DateTimeCz($this->a[Sql::ZACATEK]);
        }

        return $this->a[Sql::ZACATEK]
            ?: null;
    }

    /** Je aktivita už proběhlá resp. už uzavřená pro změny? */
    public function zamcena(): bool
    {
        return $this->stav()->jeZamcena();
    }

    private function posledniZmenaAPosledniStav(): array
    {
        return dbOneLine(<<<SQL
SELECT akce_stavy_log.id_stav, akce_stavy_log.kdy FROM akce_stavy_log
JOIN akce_seznam ON akce_stavy_log.id_akce = akce_seznam.id_akce
JOIN akce_stav ON akce_stavy_log.id_stav = akce_stav.id_stav
WHERE akce_stavy_log.id_akce = {$this->id()}
ORDER BY akce_stavy_log.akce_stavy_log_id DESC -- autoincrement, takže nejnovější má největší ID
LIMIT 1
SQL,
        )
            ?: [];
    }

    public function ucastniciOdebratelni(Uzivatel $odhlasujici): bool
    {
        return $this->ucastniciOdebratelniDo($odhlasujici) >= $this->systemoveNastaveni->ted();
    }

    public function ucastniciOdebratelniDo(Uzivatel $odhlasujici): \DateTimeImmutable
    {
        if (!$this->probehnuta()) {
            return $this->systemoveNastaveni->spocitanyKonecLetosnihoGameconu();
        }
        // Ze zamčené aktivity mohou účastníky odebírat (odpotvrzovat) jen její vypravěči či z admin stránky Prezence
        if ($this->zamcena()
            && ($this->maOrganizatora($odhlasujici) || $odhlasujici->maPravoNaPristupDoPrezence())
        ) {
            return $this->systemoveNastaveni->spocitanyKonecLetosnihoGameconu();
        }

        /*
         * Nechceme dovolit editaci účastníků už uzavřených aktivit ani vypravěčům a adminům.
         * (při odebrání by jim naskákala storna, při opětovném přidání bychom museli storno zrušit)
         */

        return $this->systemoveNastaveni->ted()->modify('-1 second');
    }

    public function lzeJestePridavatUcastniky(Uzivatel $prihlasujici): bool
    {
        return $this->ucastniciPridatelniDo($prihlasujici) >= $this->systemoveNastaveni->ted();
    }

    public function ucastniciPridatelniDo(Uzivatel $prihlasujici): \DateTimeImmutable
    {
        if ($prihlasujici->maPravoNaZmenuHistorieAktivit()) {
            // až do začátku příštího GC
            return \DateTimeImmutable::createFromMutable(
                DateTimeGamecon::zacatekGameconu($this->systemoveNastaveni->rocnik() + 1),
            );
        }

        if (!$this->zamcena() && !$this->uzavrena()) {
            return $this->systemoveNastaveni->ucastniciPridatelniDoNeuzavrenePrezenceDo();
        }

        if (!$this->maOrganizatora($prihlasujici) && !$prihlasujici->maPravoNaPristupDoPrezence()) {
            // na zamknutou nebo dokonce uzavřenou aktivitu už mohou účastníky přidávat jen organizátoři nebo někteří admini
            return $this->dejDrivejsiZacatekNeboPredChvilkou();
        }
        // jak organizátoři tak admini s přístupem do Prezence mohou stále přidávat na zamčenou aktivitu
        if (!$this->uzavrena()) {
            return $this->systemoveNastaveni->ucastniciPridatelniDoNeuzavrenePrezenceDo();
        }
        if (!$this->maOrganizatora($prihlasujici)) {
            // admini s přístupem do Prezence, kteří nejsou vypravěči této aktivity, nemohou přidávat účastníky do uzavřené aktivity
            return $this->dejDrivejsiZacatekNeboPredChvilkou();
        }
        if (!$this->konec()) {
            return $this->systemoveNastaveni->spocitanyKonecLetosnihoGameconu();
        }

        // vypravěči mohou přidávat účastníky k uzavřené aktivitě ještě několik minut po jejím konci
        return \DateTimeImmutable::createFromMutable(
            (clone $this->konec())
                ->modify("+ {$this->systemoveNastaveni->ucastnikyLzePridatXMinutPoUzavreniAktivity()} minutes"),
        );
    }

    private function dejDrivejsiZacatekNeboPredChvilkou(): \DateTimeImmutable
    {
        $zacatekAktivity = $this->zacatek();
        $predChvilkou = $this->systemoveNastaveni->ted()->modify('-1 second');
        if (!$zacatekAktivity) {
            return $predChvilkou;
        }
        $zacatekAktivity = \DateTimeImmutable::createFromMutable($zacatekAktivity);

        return min($zacatekAktivity, $predChvilkou);
    }

    /** Je aktivita už proběhlá resp. už uzavřená pro změny? */
    public function uzavrena(): bool
    {
        return $this->stav()->jeUzavrena();
    }

    /** Zamče aktivitu pro další změny (k použití před jejím začátkem) */
    public function zamkni()
    {
        $this->zmenStavNa(StavAktivity::ZAMCENA);
    }

    private function zmenStavNa(int $stav)
    {
        dbQuery('UPDATE akce_seznam SET stav = $0 WHERE id_akce = ' . $this->id(), [$stav]);
        $this->a[Sql::STAV] = $stav;
        $this->stav = $stav;
        $this->zalogujZmenuStavu($stav);
    }

    /**
     * Stav zapsaný při uložení rovnou do akce_seznam (editace, import) jde do logu jako každá jiná změna stavu, ale jen
     * když se opravdu změnil: import posílá stav i beze změny a online prezence bere každý řádek logu za změnu.
     * Nová aktivita ve stavu nová do logu nejde, aktivita bez záznamu v logu je nová.
     *
     * @param int|null $puvodniStav null u nové aktivity
     */
    private function zalogujStavPoUlozeni(?int $puvodniStav): void
    {
        $stav = $this->idStavu();
        if ($stav === null || $stav === $puvodniStav || ($puvodniStav === null && $stav === StavAktivity::NOVA)) {
            return;
        }
        $this->zalogujZmenuStavu($stav);
    }

    private function zalogujZmenuStavu(int $novyStav)
    {
        dbQuery('INSERT INTO akce_stavy_log(id_akce, id_stav, kdy) VALUES ($0, $1, NOW())', [$this->id(), $novyStav]);
        RazitkoPosledniZmenyPrihlaseni::smazRazitkaPoslednichZmen($this, $this->dejFilesystem());

        $this->touchDirtyFlag(ProgramStaticFileType::AKTIVITY);
    }

    /** Označí aktivitu jako uzavřenou, s vyplněnou prezencí */
    public function uzavri()
    {
        if (!$this->stav()->jeZamcena()) {
            $this->zamkni();
        }
        $this->zmenStavNa(StavAktivity::UZAVRENA);
    }

    /**
     * @param \DateTimeInterface $zacinajiciDo
     * @return array|int[]
     */
    public static function zamkniZacinajiciDo(
        \DateTimeInterface  $zacinajiciDo,
        ?SystemoveNastaveni $systemoveNastaveni = null,
    ): array {
        $systemoveNastaveni ??= SystemoveNastaveni::zGlobals();

        $ids = dbOneArray(<<<SQL
SELECT id_akce FROM akce_seznam
WHERE zacatek <= $0
    AND stav IN ($1)
    AND rok = $2
SQL,
            [
                0 => $zacinajiciDo->format(DateTimeCz::FORMAT_DB),
                1 => [
                    StavAktivity::NOVA,
                    StavAktivity::AKTIVOVANA,
                    StavAktivity::PUBLIKOVANA,
                    StavAktivity::PRIPRAVENA,
                    StavAktivity::SYSTEMOVA,
                ],
                2 => $systemoveNastaveni->rocnik(),
            ],
        );
        $ids = array_map('intval', $ids);
        foreach ($ids as $id) {
            Aktivita::zId($id, true)->zamkni();
        }

        return $ids;
    }

    /**
     * @param \DateTimeInterface $konciciNejmeneDo
     * @param \DateTimeInterface $konciciNejviceDo
     * @return int
     */
    public static function upozorniNaNeuzavreneKonciciOdDo(
        \DateTimeInterface  $konciciNejmeneDo,
        \DateTimeInterface  $konciciNejviceDo,
        ?SystemoveNastaveni $systemoveNastaveni = null,
    ): int {
        $systemoveNastaveni ??= SystemoveNastaveni::zGlobals();

        $ids = dbOneArray(<<<SQL
SELECT akce_seznam.id_akce
FROM akce_seznam
WHERE akce_seznam.konec BETWEEN $0 AND $1
    AND akce_seznam.stav NOT IN ($2)
    AND akce_seznam.rok = $3
    AND akce_seznam.cena > 0 -- u aktivit zdarma nás prezence tolik netrápí
SQL,
            [
                0 => $konciciNejmeneDo->format(DateTimeCz::FORMAT_DB),
                1 => $konciciNejviceDo->format(DateTimeCz::FORMAT_DB),
                2 => [StavAktivity::UZAVRENA, StavAktivity::SYSTEMOVA],
                3 => $systemoveNastaveni->rocnik(),
            ],
        );

        /** @var Aktivita[][] $vypraveciAktivit */
        $vypraveciAktivit = [];
        $ids = array_map('intval', $ids);
        foreach ($ids as $id) {
            $neuzavrenaAktivita = Aktivita::zId($id, true);
            foreach ($neuzavrenaAktivita->dejOrganizatoriIds() as $idVypravece) {
                $vypraveciAktivit[$idVypravece] = $vypraveciAktivit[$idVypravece] ?? [];
                $vypraveciAktivit[$idVypravece][] = $neuzavrenaAktivita;
            }
        }

        $emailoveSablony = EmailoveSablony::zGlobals();
        foreach ($vypraveciAktivit as $idVypravece => $neuzavreneAktivity) {
            $vypravec = Uzivatel::zId($idVypravece); // například nechceme posílat mail vypravěčským skupinám
            if ((!$vypravec->jeVypravec() && !$vypravec->jePartner()) || $vypravec->mrtvyMail()) {
                continue;
            }
            $jazyk        = $emailoveSablony->jazykProUcet(KodEmailoveSablonyEnum::UZAVRENI_PREZENCE, $vypravec);
            $radkyAktivit = [];
            foreach ($neuzavreneAktivity as $neuzavrenaAktivita) {
                $url            = $vypravec->mojeAktivityAdminUrl()
                                  . '#' . OnlinePrezenceHtml::nazevProAnchor($neuzavrenaAktivita);
                $konec          = $neuzavrenaAktivita->konec();
                $skoncila       = $jazyk === Jazyk::CESTINA
                    ? "skončila {$konec->formatCasNaMinutyStandard()}"
                    : 'ended ' . DatumVJazyce::podleFormatuZeSablony($konec, 'FORMAT_CAS_NA_MINUTY_STANDARD', $jazyk);
                $radkyAktivit[] = "<a href='" . htmlspecialchars($url, ENT_QUOTES) . "'>" . htmlspecialchars($neuzavrenaAktivita->nazev(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false) . "</a> ($skoncila)";
            }
            $pocet = count($neuzavreneAktivity);
            $emailoveSablony
                ->vytvorMail(KodEmailoveSablonyEnum::UZAVRENI_PREZENCE, [
                    'na_aktivitach' => match ($jazyk) {
                        Jazyk::CESTINA    => $pocet === 1
                            ? 'aktivitě'
                            : ($pocet . ' aktivitách'),
                        Jazyk::ANGLICTINA => $pocet === 1
                            ? 'your activity'
                            : ($pocet . ' activities'),
                    },
                    'aktivity'      => implode('<br>', $radkyAktivit),
                ], $jazyk)
                ->adresat($vypravec->mail())
                ->odeslat();
        }

        return count($vypraveciAktivit);
    }

    /**
     * Vrátí pole aktivit s zadaným filtrem a řazením. Filtr funguje jako asoc.
     * pole s filtrovanými hodnotami, řazení jako pole s pořadím dle priorit.
     * Podporované volby filtru: (vše id nebo boolean)
     *  rok, typ, organizator, jenViditelne
     * @return Aktivita[]
     * @todo explicitní filtr i pro řazení (např. pole jako mapa veřejný řadící
     *  parametr => sloupec
     */
    public static function zFiltru(
        SystemoveNastaveni    $systemoveNastaveni,
        array                 $filtr,
        array                 $razeni = [],
        ?int                  $limit = null,
        bool                  $prednacitat = false,
    ): array {
        // sestavení filtrů
        $wheres1 = [];
        if (!empty($filtr[FiltrAktivity::ROK])) {
            $wheres1[] = 'a.rok = ' . (int)$filtr[FiltrAktivity::ROK];
        }
        if (!empty($filtr[FiltrAktivity::NAZEV_AKCE])) {
            $wheres1[] = 'TRIM(a.nazev_akce) = ' . dbQv(trim($filtr[FiltrAktivity::NAZEV_AKCE]));
        }
        if (!empty($filtr[FiltrAktivity::TYP])) {
            $wheres1[] = 'a.typ = ' . (int)$filtr[FiltrAktivity::TYP];
        }
        if (!empty($filtr[FiltrAktivity::ORGANIZATOR])) {
            $wheres1[] = 'a.id_akce IN (SELECT id_akce FROM akce_organizatori WHERE id_uzivatele = ' . (int)$filtr[FiltrAktivity::ORGANIZATOR] . ')';
        }
        if (!empty($filtr[FiltrAktivity::JEN_VIDITELNE])) {
            $wheres1[] = 'a.stav IN (' . implode(',', StavAktivity::bezneViditelneStavy()) . ')
                AND NOT (a.typ IN (' . implode(',', TypAktivity::interniTypy()) . ') AND a.stav IN (' . implode(',', StavAktivity::probehnuteStavy()/** stejné jako @see Aktivita::probehnuta */) . '))';
        }
        if (!empty($filtr[FiltrAktivity::JEN_ZAMCENE])) {
            $wheres1[] = 'a.stav = ' . StavAktivity::ZAMCENA;
        }
        if (!empty($filtr[FiltrAktivity::JEN_NEUZAVRENE])) {
            $wheres1[] = 'a.stav != ' . StavAktivity::UZAVRENA;
        }
        if (!empty($filtr[FiltrAktivity::JEN_NEVYPLNENE])) { // byli tam přihlášení nějací hráči a nikdo nedorazil
            $wheres1[] = 'NOT EXISTS(SELECT 1 FROM akce_prihlaseni ap WHERE ap.id_akce = a.id_akce AND ap.id_stavu_prihlaseni IN (' . StavPrihlaseni::PRIHLASEN_A_DORAZIL . ', ' . StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK . '))';
            $wheres1[] = 'EXISTS(SELECT 1 FROM akce_prihlaseni_spec aps WHERE aps.id_akce = a.id_akce AND aps.id_stavu_prihlaseni = ' . StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL . ')';
        }
        if (!empty($filtr[FiltrAktivity::JEN_BEZ_PRIHLASENYCH])) {
            $wheres1[] = 'NOT EXISTS(SELECT 1 FROM akce_prihlaseni WHERE akce_prihlaseni.id_akce = a.id_akce)';
        }
        if (!empty($filtr[FiltrAktivity::OD])) {
            $wheres1[] = dbQv($filtr[FiltrAktivity::OD]) . ' <= a.zacatek';
        }
        if (!empty($filtr[FiltrAktivity::DO])) {
            $wheres1[] = 'a.zacatek <= ' . dbQv($filtr[FiltrAktivity::DO]);
        }
        if (!empty($filtr[FiltrAktivity::STAV])) {
            $wheres1[] = 'a.stav IN (' . dbQv($filtr[FiltrAktivity::STAV]) . ')';
        }
        if (!empty($filtr[FiltrAktivity::BEZ_DALSICH_KOL])) {
            $wheres1[] = 'NOT (a.typ IN (' . TypAktivity::DRD . ',' . TypAktivity::LKD . ') AND cena = 0)';
        }
        if (!empty($filtr[FiltrAktivity::PRIHLASENI])) {
            $wheres1[] = 'EXISTS (SELECT 1 FROM akce_prihlaseni AS p WHERE p.id_akce = a.id_akce AND p.id_uzivatele IN (' . dbQa((array)$filtr[FiltrAktivity::PRIHLASENI]) . '))';
        }
        $where1 = implode(' AND ', $wheres1)
            ?: 'TRUE';
        $order = null;
        $phpRazeni = [];
        $orderBy = [];
        foreach ($razeni as $sloupec) {
            $directionRegExp = '~\s(?<direction>ASC|DESC)\s*$~i';
            preg_match($directionRegExp, $sloupec, $matches);
            $direction = 'ASC';
            if (!empty($matches['direction'])) {
                $direction = strtoupper(trim($matches['direction']));
                $sloupec = preg_replace($directionRegExp, '', $sloupec);
            }
            if ($sloupec === 'organizatori') {
                $phpRazeni[$sloupec] = $direction;
            } else {
                $orderBy[] = sprintf('%s %s', dbQi($sloupec), $direction);
            }
        }
        if (count($orderBy) > 0) {
            $order = 'ORDER BY ' . implode(', ', $orderBy);
        }

        // select
        $aktivity = self::zWhere(
            systemoveNastaveni: $systemoveNastaveni,
            where1: 'WHERE ' . $where1,
            order: $order,
            limit: $limit,
            prednacitat: $prednacitat,
        );

        // řazení v php
        if (!empty($phpRazeni['organizatori'])) { // prozatím podporujeme jen řazení dle orga
            if ($phpRazeni['organizatori'] === 'DESC') {
                usort(
                    $aktivity,
                    static function (
                        Aktivita $a,
                        Aktivita $b,
                    ) {
                        $jmenoA = $a->organizatori()
                            ? current($a->organizatori())->jmenoNick()
                            : '';
                        $jmenoB = $b->organizatori()
                            ? current($b->organizatori())->jmenoNick()
                            : '';

                        return strcmp($jmenoB, $jmenoA);
                    },
                );
            } else {
                usort(
                    $aktivity,
                    static function (
                        Aktivita $a,
                        Aktivita $b,
                    ) {
                        $jmenoA = $a->organizatori()
                            ? current($a->organizatori())->jmenoNick()
                            : '';
                        $jmenoB = $b->organizatori()
                            ? current($b->organizatori())->jmenoNick()
                            : '';

                        return strcmp($jmenoA, $jmenoB);
                    },
                );
            }
        }

        return $aktivity;
    }

    /**
     * Pokusí se vyčíst aktivitu z dodaného ID.
     * @return self|null
     */
    public static function zId(
        string | int | null $id,
        bool                $zCache = false,
        SystemoveNastaveni  $systemoveNastaveni = null,
    ): ?Aktivita {
        if (!$id) {
            return null;
        }
        $id = (int)$id;
        if (!$id) {
            return null;
        }
        if ($zCache) {
            $cachovanaAktivita = self::$objekty['ids'][$id] ?? null;
            if ($cachovanaAktivita) {
                return $cachovanaAktivita;
            }
        }
        $systemoveNastaveni ??= SystemoveNastaveni::zGlobals();
        $aktivita = current(self::zWhere(
            systemoveNastaveni: $systemoveNastaveni,
            where1: 'WHERE a.id_akce=' . $id,
        ));
        if (!$aktivita) {
            return null;
        }
        if ($zCache) {
            self::$objekty['ids'][$id] = $aktivita;
        }

        return $aktivita;
    }

    /**
     * Načte aktivitu z pole ID nebo řetězce odděleného čárkami
     * @return Aktivita[]
     */
    public static function zIds(
        $ids,
        SystemoveNastaveni $systemoveNastaveni = null,
        bool $prednacitat = false,
    ): array {
        if (empty($ids)) {
            return [];
        }
        if (!is_array($ids)) {
            $ids = explode(',', $ids);
        }
        $ids = array_map('trim', $ids);
        $ids = array_filter($ids, static function (
            $id,
        ) {
            return $id !== '';
        });
        if (empty($ids)) {
            return [];
        }

        return self::zWhere(
            systemoveNastaveni: $systemoveNastaveni ?? SystemoveNastaveni::zGlobals(),
            where1: 'WHERE a.id_akce IN(' . dbQa($ids) . ')',
            prednacitat: $prednacitat,
        );
    }

    public static function prednactiVse(SystemoveNastaveni $systemoveNastaveni): void
    {
        $aktivity = self::zWhere(
            systemoveNastaveni: $systemoveNastaveni,
        );
        foreach ($aktivity as $aktivita) {
            self::$objekty['ids'][$aktivita->id()] = $aktivita;
        }
    }

    public static function smazCache(): void
    {
        self::$objekty = [];
        self::$prihlaseniRawCache = [];
        self::$prihlaseniRawArrayCache = [];
        self::$seznamUcastnikuCache = [];
        self::$seznamUcastnikuNacteneRoky = [];
    }

    /**
     * Vrátí všechny aktivity, které vede daný uživatel
     * @return array<Aktivita>
     */
    public static function zOrganizatora(
        Uzivatel            $u,
        ?SystemoveNastaveni $systemoveNastaveni = null,
    ): array {
        $systemoveNastaveni ??= SystemoveNastaveni::zGlobals();

        return self::zWhere(
            systemoveNastaveni: $systemoveNastaveni,
            where1: "WHERE EXISTS (SELECT * FROM akce_organizatori ao WHERE ao.id_akce = a.id_akce AND ao.id_uzivatele = {$u->id()}) AND a.rok = {$systemoveNastaveni->rocnik()}",
        );
    }

    public function maOrganizatora(Uzivatel $organizator): bool
    {
        return in_array($organizator->id(), $this->dejOrganizatoriIds());
    }

    /**
     * Vrátí aktivity z rozmezí (aktuálně s začátkem v rozmezí konkrétně)
     * @return Aktivita[]
     * @todo možno přidat flag 'celé v rozmezí'
     */
    public static function zRozmezi(
        \DateTimeInterface  $od,
        \DateTimeInterface  $do,
                            $flags = 0,
                            $razeni = [],
        ?SystemoveNastaveni $systemoveNastaveni = null,
    ): array {
        $aktivity = self::zFiltru(
            systemoveNastaveni: $systemoveNastaveni ?? SystemoveNastaveni::zGlobals(),
            filtr: [
                FiltrAktivity::JEN_VIDITELNE  => (bool)($flags & self::VEREJNE),
                FiltrAktivity::JEN_ZAMCENE    => (bool)($flags & self::ZAMCENE),
                FiltrAktivity::JEN_NEUZAVRENE => (bool)($flags & self::NEUZAVRENE),
                FiltrAktivity::OD             => $od->format(DateTimeCz::FORMAT_DB),
                FiltrAktivity::DO             => $do->format(DateTimeCz::FORMAT_DB),
            ],
            razeni: $razeni,
        );
        if ($flags & self::JEN_VOLNE) {
            foreach ($aktivity as $i => $aktivita) {
                if ($aktivita->volnoPro() === VolnoProEnum::PLNO) {
                    unset($aktivity[$i]);
                }
            }
        }

        return $aktivity;
    }

    /**
     * Různé začátky aktivit v rozmezí, s přesností na minuty (aktivity začínají i po čtvrthodinách)
     * @param DateTimeCz $od
     * @param DateTimeCz $do
     * @param int $flags
     * @param array|string[] $razeni
     * @return array|DateTimeCz[]
     */
    public static function zacatkyAktivit(
        DateTimeCz $od,
        DateTimeCz $do,
                   $flags = 0,
                   $razeni = [],
    ): array {
        $aktivity = self::zRozmezi($od, $do, $flags, $razeni);
        /** @var \DateTime[][] $zacatky */
        $zacatky = [];
        foreach ($aktivity as $aktivita) {
            $zacatekVMinutach = $aktivita->zacatek()->format('YmdHi');
            if (!array_key_exists($zacatekVMinutach, $zacatky)) {
                $zacatky[$zacatekVMinutach] = $aktivita->zacatek();
            }
        }

        return $zacatky;
    }

    /**
     * Vrátí iterátor s aktivitami podle zadané where klauzule. Alias tabulky
     * akce_seznam je 'a'.
     * @param string $where1 obsah where klauzule (bez úvodního klíč. slova WHERE)
     * @param array|null $args volitelné pole argumentů pro dbQueryS()
     * @param string $order volitelně celá klauzule ORDER BY včetně klíč. slova
     * @return Aktivita[]
     */
    protected static function zWhere(
        SystemoveNastaveni    $systemoveNastaveni,
        ?string               $select = null,
        string                $where1 = '',
        ?array                $args = null,
        ?string               $order = null,
        ?int                  $limit = null,
        bool                  $prednacitat = false,
    ): array {
        $select ??= 'NULL AS _';
        $limitSql = $limit !== null
            ? "LIMIT $limit"
            : '';

        $plainSql = dbQueryAssemble(
            q: <<<SQL
                SELECT
                    $select,
                    (SELECT GROUP_CONCAT(akce_sjednocene_tagy.id_tagu ORDER BY kategorie_sjednocenych_tagu.poradi, sjednocene_tagy.nazev)
                        FROM akce_sjednocene_tagy
                        JOIN sjednocene_tagy ON sjednocene_tagy.id = akce_sjednocene_tagy.id_tagu
                        JOIN kategorie_sjednocenych_tagu ON kategorie_sjednocenych_tagu.id = sjednocene_tagy.id_kategorie_tagu
                        WHERE akce_sjednocene_tagy.id_akce = a.id_akce
                    ) AS ids_tagu,
                    (SELECT COALESCE(GROUP_CONCAT(akce_organizatori.id_uzivatele SEPARATOR ','), '')
                        FROM akce_organizatori
                        WHERE akce_organizatori.id_akce = a.id_akce
                    ) AS organizatori,
                    a.*,
                    IF(a.patri_pod, (SELECT MAX(url_akce) FROM akce_seznam WHERE patri_pod = a.patri_pod), a.url_akce) AS url_temp
                FROM akce_seznam a
                $where1
                $order
                $limitSql
            SQL,
            pole: $args ?? [],
        );
        $result = dbFetchAll($plainSql);

        $kolekce = []; // pomocný sdílený seznam aktivit pro přednačítání

        foreach ($result as $r) {
            $r[Sql::URL_AKCE] = $r['url_temp'];
            $aktivita = new static(
                dbRow: $r,
                systemoveNastaveni: $systemoveNastaveni,
                prednacitat: $prednacitat,
            );
            $aktivita->typ = $r[Sql::TYP];
            $aktivita->stav = $r[Sql::STAV];

            $aktivita->kolekce = &$kolekce;
            $aktivita->kolekce[$r[Sql::ID_AKCE]] = $aktivita;
        }

        return array_values($kolekce);
    }

    public static function idExistujiciInstancePodleUrl(
        string $url,
        int    $rocnik,
        int    $typId,
    ): ?int {
        $idInstance = dbOneCol(<<<SQL
SELECT akce_seznam.patri_pod
FROM akce_seznam
WHERE akce_seznam.url_akce = $1 AND akce_seznam.rok = $2 AND akce_seznam.typ = $3 AND akce_seznam.patri_pod IS NOT NULL
LIMIT 1
SQL
            , [$url, $rocnik, $typId],
        );

        return $idInstance
            ? (int)$idInstance
            : null;
    }

    public static function idMozneHlavniAktivityPodleUrl(
        string $url,
        int    $rocnik,
        int    $typId,
    ): ?int {
        $idHlavniAktivity = dbOneCol(<<<SQL
SELECT MIN(akce_seznam.id_akce)
FROM akce_seznam
WHERE akce_seznam.url_akce = $1 AND akce_seznam.rok = $2 AND akce_seznam.typ = $3
SQL
            , [$url, $rocnik, $typId],
        );

        return $idHlavniAktivity
            ? (int)$idHlavniAktivity
            : null;
    }

    public static function moznaHlavniAktivitaPodleUrl(
        string $url,
        int    $rocnik,
        int    $typId,
    ): ?Aktivita {
        $idHlavniAktivity = static::idMozneHlavniAktivityPodleUrl($url, $rocnik, $typId);
        if (!$idHlavniAktivity) {
            return null;
        }

        return static::zId($idHlavniAktivity);
    }

    /**
     * @return Aktivita[]
     */
    public static function dejZruseneAktivityUzivatele(
        \Uzivatel $uzivatel,
        string    $zdrojOdhlaseni,
        int       $rocnik,
    ): array {
        $idcka = dbFetchColumn(<<<SQL
            SELECT id_akce
            FROM akce_prihlaseni_log
            WHERE akce_prihlaseni_log.zdroj_zmeny = $0
                AND akce_prihlaseni_log.id_uzivatele = {$uzivatel->id()}
                AND akce_prihlaseni_log.rocnik = {$rocnik}
            SQL,
            [$zdrojOdhlaseni],
        );

        return static::zIds($idcka);
    }
}
