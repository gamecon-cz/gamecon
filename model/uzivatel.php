<?php

declare(strict_types=1);

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\FiltrAktivity;
use Gamecon\Aktivita\SqlStruktura\AkceSeznamSqlStruktura;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Cache\ProgramStaticFileGenerator;
use Gamecon\Cache\ProgramStaticFileType;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Cas\DateTimeGamecon;
use Gamecon\Cas\DatumVJazyce;
use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablony;
use Gamecon\Kanaly\GcMail;
use Gamecon\Logger\Zaznamnik;
use Gamecon\Pravo;
use Gamecon\Role\Role;
use Gamecon\Role\RolePodleRocniku;
use Gamecon\Shop\Shop;
use Gamecon\Stat;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Uzivatel\Exceptions\DuplicitniEmail;
use Gamecon\Uzivatel\Exceptions\DuplicitniLogin;
use Gamecon\Uzivatel\Finance;
use Gamecon\Uzivatel\Medailonek;
use Gamecon\Uzivatel\Pohlavi;
use Gamecon\Uzivatel\PrepnutiNaUzivatele;
use Gamecon\Uzivatel\SqlStruktura\UzivateleHodnotySqlStruktura as Sql;
use Gamecon\Uzivatel\TextOSobe;
use Gamecon\Uzivatel\TrvalePrihlaseni;
use Gamecon\Uzivatel\UserController;
use Gamecon\Uzivatel\UserRepository;
use Gamecon\Uzivatel\UzivatelSlucovani;
use Gamecon\Uzivatel\ZpusobZobrazeniNaWebu;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\Web\ZpracovaneObrazky;

/**
 * Třída popisující uživatele a jeho vlastnosti
 *
 * For Doctrine entity equivalent @see \App\Entity\User
 *
 * @method static array<Uzivatel> zVsech(bool $zCache = false)
 *
 * @todo načítání separátního (nepřihlášeného uživatele) např. pro účely schi-
 *   zofrenie v adminovi (nehrozí špatný přístup při nadměrném volání např. při
 *   práci s více uživateli někde jinde?)
 */
class Uzivatel extends DbObject
{
    protected static $tabulka = Sql::UZIVATELE_HODNOTY_TABULKA;
    protected static ?string $aliasTabulky = 'u';
    protected static $pk = Sql::ID_UZIVATELE;
    private static array $objekty = [];

    public const POSAZEN = 'posazen';
    public const SESAZEN = 'sesazen';

    public const UZIVATEL_PRACOVNI = 'uzivatel_pracovni';
    public const UZIVATEL = 'uzivatel';

    /**
     * Klíč v session pod {@see self::UZIVATEL}: hodnota sloupce `razitko_prihlaseni` v okamžiku přihlášení.
     * Odhlášení ostatních zařízení a změna hesla razítko vymění, a tím ukončí session všude,
     * kde si ho nepřepíšou na nové. Viz {@see self::zmenRazitkoPrihlaseni()}.
     *
     * Razítko NULL se nekontroluje: uživatel ho ještě nevyměnil, takže platí i session z doby
     * před nasazením, které razítko nemají.
     */
    private const string SESSION_RAZITKO_PRIHLASENI = 'razitko_prihlaseni';

    /**
     * Klíč v session pod {@see self::UZIVATEL}: id trvalého přihlášení tohoto prohlížeče, aby ho zrušilo
     * i odhlášení v adminu, který cookie trvalého přihlášení nevidí.
     */
    private const string SESSION_ID_TRVALEHO_PRIHLASENI = 'id_trvaleho_prihlaseni';

    /**
     * Sloupce tabulky uzivatele_hodnoty, jejichž změny se auditují do
     * uzivatele_hodnoty_log (viz zalogujZmenuOsobnichUdaju). Vědomě sem NEpatří:
     * - finanční / systémové / cache sloupce (zustatek, random, registrovan,
     *   nechce_maily, mrtvy_mail, forum_razeni, z_rychloregistrace, …),
     * - op (číslo dokladu) – šifruje se nedeterministicky, loguje se zvlášť
     *   přes zalogujZmenuOp() s porovnáním dešifrovaného plaintextu.
     */
    public const LOGOVANE_OSOBNI_SLOUPCE = [
        Sql::LOGIN_UZIVATELE,
        Sql::JMENO_UZIVATELE,
        Sql::PRIJMENI_UZIVATELE,
        Sql::EMAIL1_UZIVATELE,
        Sql::TELEFON_UZIVATELE,
        Sql::DATUM_NAROZENI,
        Sql::POHLAVI,
        Sql::ULICE_A_CP_UZIVATELE,
        Sql::MESTO_UZIVATELE,
        Sql::PSC_UZIVATELE,
        Sql::STAT_UZIVATELE,
        Sql::STATNI_OBCANSTVI,
        Sql::TYP_DOKLADU_TOTOZNOSTI,
        Sql::HESLO_MD5,
        Sql::UBYTOVAN_S,
        Sql::NECHCE_UBYTOVANI,
        Sql::POZNAMKA,
        Sql::INFOPULT_POZNAMKA,
        Sql::POMOC_TYP,
        Sql::POMOC_VICE,
        Sql::ZPUSOB_ZOBRAZENI_NA_WEBU,
        Sql::POTVRZENI_ZAKONNEHO_ZASTUPCE,
    ];

    /**
     * Sloupce z LOGOVANE_OSOBNI_SLOUPCE, u kterých log zaznamená jen to, že se
     * změnily, a hodnotu nahradí SKRYTA_HODNOTA_V_LOGU. Hash hesla v logu nemá co
     * dělat: zůstal by tam napořád a dal by se lámat i po další změně hesla.
     */
    private const SKRYTE_HODNOTY_V_LOGU = [
        Sql::HESLO_MD5,
    ];
    public const SKRYTA_HODNOTA_V_LOGU = '***';

    public const FAKE = 0x01;  // modifikátor "fake uživatel"
    public const SYSTEM = 1;     // id uživatele reprezentujícího systém (např. "operaci provedl systém")
    public const SYSTEM_LOGIN = 'SYSTEM';

    public const TYPY_DOKLADU = [
        self::TYP_DOKLADU_OP,
        self::TYP_DOKLADU_PAS,
        self::TYP_DOKLADU_JINY,
    ];
    public const TYP_DOKLADU_OP = 'op';
    public const TYP_DOKLADU_PAS = 'pas';
    public const TYP_DOKLADU_JINY = 'jiny';
    public const ZAMCENE_UDAJE_PO_KONTROLE_INFOPULTEM = [
        Sql::TYP_DOKLADU_TOTOZNOSTI,
        Sql::OP,
        Sql::JMENO_UZIVATELE,
        Sql::PRIJMENI_UZIVATELE,
        Sql::DATUM_NAROZENI,
        Sql::ULICE_A_CP_UZIVATELE,
        Sql::MESTO_UZIVATELE,
        Sql::PSC_UZIVATELE,
        Sql::STAT_UZIVATELE,
    ];

    /**
     * @var array<int, array<int, int|string>>
     */
    private array $organizovaneAktivityIds = [];
    private ?array $historiePrihlaseni = null;

    public static function povinneUdajeProRegistraci(bool $vcetneProUbytovani = false): array
    {
        $povinneUdaje = [
            Sql::JMENO_UZIVATELE    => 'Jméno',
            Sql::PRIJMENI_UZIVATELE => 'Příjmení',
            Sql::TELEFON_UZIVATELE  => 'Telefon',
            Sql::EMAIL1_UZIVATELE   => 'E-mail',
            Sql::LOGIN_UZIVATELE    => 'Přezdívka',
            Sql::POHLAVI            => 'Pohlaví',
        ];
        if ($vcetneProUbytovani) {
            $povinneUdaje = [
                ...$povinneUdaje,
                ...[
                    Sql::DATUM_NAROZENI         => 'Datum narození',
                    Sql::ULICE_A_CP_UZIVATELE   => 'Ulice a číslo popisné',
                    Sql::MESTO_UZIVATELE        => 'Město',
                    Sql::PSC_UZIVATELE          => 'PSČ',
                    Sql::TYP_DOKLADU_TOTOZNOSTI => 'Typ dokladu totožnosti',
                    Sql::OP                     => 'Číslo dokladu totožnosti',
                    Sql::STATNI_OBCANSTVI       => 'Státní občanství',
                ],
            ];
        }

        return $povinneUdaje;
    }

    /**
     * @return string[]
     */
    public static function zamceneUdajePoKontroleNaInfopultu(): array
    {
        return self::ZAMCENE_UDAJE_PO_KONTROLE_INFOPULTEM;
    }

    /**
     * Odstraní z pole údajů sloupce zamčené po kontrole na infopultu.
     * Používá se při cestách ukládání přes Uzivatel::uprav (např. webové nastavení účastníka).
     * Admin cesty s přímým dbUpdate tímto omezením neprochází.
     */
    public function odeberZamceneUdajePoKontrole(array $udaje): array
    {
        if (! $this->maZkontrolovaneUdaje()) {
            return $udaje;
        }

        foreach (self::ZAMCENE_UDAJE_PO_KONTROLE_INFOPULTEM as $sloupec) {
            unset($udaje[$sloupec]);
        }

        return $udaje;
    }

    /**
     * @return Uzivatel[]
     */
    public static function vsichni(): array
    {
        $ids = dbOneArray(<<<SQL
SELECT DISTINCT uzivatele_hodnoty.id_uzivatele
FROM uzivatele_hodnoty
SQL,
        );

        return static::zIds($ids);
    }

    /**
     * @return Uzivatel[]
     */
    public static function poradateleAktivit(): array
    {
        $ids = dbOneArray(<<<SQL
SELECT DISTINCT uzivatele_hodnoty.id_uzivatele
FROM uzivatele_hodnoty
JOIN platne_role_uzivatelu ON uzivatele_hodnoty.id_uzivatele = platne_role_uzivatelu.id_uzivatele
JOIN prava_role ON platne_role_uzivatelu.id_role = prava_role.id_role
WHERE prava_role.id_prava = $1
SQL, [Pravo::PORADANI_AKTIVIT],
        );

        return static::zIds($ids);
    }

    protected ?array $aktivityIdsJakoSledujici = null; // pole s klíči id aktvit, kde je jako sledující
    protected ?array $prihlaseneAktivityIds = null; // pole s klíči id aktvit, kde je jako sledující
    protected $klic = '';
    protected $idsRoli;         // pole s klíči id židlí uživatele
    protected Medailonek|false|null $medailonek = null;
    protected $finance;
    protected $shop;

    private $kdySeRegistrovalNaLetosniGc;
    private SystemoveNastaveni $systemoveNastaveni;

    public function __construct(
        array $uzivatel,
        ?SystemoveNastaveni $systemoveNastaveni = null,
    ) {
        if (array_keys_exist(['id_uzivatele'], $uzivatel)) {
            parent::__construct($uzivatel);
            $this->systemoveNastaveni = $systemoveNastaveni ?? SystemoveNastaveni::zGlobals();
        } else {
            throw new Exception('Špatný vstup konstruktoru uživatele');
        }
    }

    /**
     * @return string adresa uživatele ve formátu Město, Ulice ČP, PSČ, stát
     */
    public function adresa()
    {
        $adresa = $this->r['mesto_uzivatele'] . ', ' . $this->r['ulice_a_cp_uzivatele'] . ', ' . $this->r['psc_uzivatele'] . ', ' . $this->stat();

        return $adresa;
    }

    /**
     * @return string adresa uživatele ve Ulice ČP
     */
    public function uliceACp(): ?string
    {
        return $this->r[Sql::ULICE_A_CP_UZIVATELE];
    }

    public function ubytovanS(?string $ubytovanS = null): string
    {
        if ($ubytovanS !== null) {
            $this->r['ubytovan_s'] = $ubytovanS;
        }

        return $this->r['ubytovan_s'] ?? '';
    }

    public function nechceUbytovani(?bool $nechceUbytovani = null): bool
    {
        if ($nechceUbytovani !== null) {
            $this->r[Sql::NECHCE_UBYTOVANI] = (int) $nechceUbytovani;
        }

        return (bool) ($this->r[Sql::NECHCE_UBYTOVANI] ?? false);
    }

    /**
     * Vrátí aboslutní adresu avataru včetně http. Pokud avatar neexistuje, vrací
     * default avatar. Pomocí adresy je docíleno, aby se při nezměně obrázku dalo
     * cacheovat.
     */
    public function avatar()
    {
        $soubor = WWW . '/soubory/systemove/avatary/' . $this->id() . '.jpg';
        if (is_file($soubor)) {
            return Nahled::zeSouboru($soubor)->pasuj(null, 100);
        }

        return self::avatarDefault();
    }

    /**
     * Vrátí defaultní avatar
     */
    public static function avatarDefault()
    {
        return URL_WEBU . '/soubory/systemove/avatary/default.png';
    }

    /**
     * Načte a uloží avatar uživatele poslaný pomoci POST. Pokud se obrázek ne-
     * poslal, nestane se nic a vrátí false.
     *
     * @param string $name název post proměnné, ve které je obrázek, např. html input
     *                     <input type="file" name="obrazek"> má $name='obrazek'. U formu je potřeba
     *                     nastavit <form method="post" enctype="multipart/form-data"> enctype aby to
     *                     fungovalo
     *
     * @return bool true pokud se obrázek nahrál a uložil, false jinak
     */
    public function avatarNactiPost($name)
    {
        try {
            $o = Obrazek::zSouboru($_FILES[$name]['tmp_name']);
        } catch (Exception $e) {
            return false; // nenačten obrázek => starý styl vracení false
        }
        $o->fitCrop(2048, 2048);
        $o->uloz(WWW . '/soubory/systemove/avatary/' . $this->id() . '.jpg');

        return true;
    }

    /**
     * Smaže avatar uživatele. (jen uživatelská část webu)
     */
    public function avatarSmaz()
    {
        if (is_file('./soubory/systemove/avatary/' . $this->id() . '.jpg')) {
            return unlink('./soubory/systemove/avatary/' . $this->id() . '.jpg');
        }

        return true; // obrázek není -> jakoby se smazal v pohodě
    }

    /**
     * Vrátí / nastaví číslo občanského průkazu.
     */
    public function cisloOp(?string $op = null)
    {
        if ($op !== null) {
            self::zalogujZmenuOp($this->id(), (string) ($this->r['op'] ?? ''), $op);
            dbQuery('
        UPDATE uzivatele_hodnoty
        SET op=$1
        WHERE id_uzivatele=' . $this->r['id_uzivatele'],
                [$op !== ''
                     ? Sifrovatko::zasifruj($op)
                     : ''],
            );

            return $op;
        }

        if (! empty($this->r['op'])) {
            return Sifrovatko::desifruj($this->r['op']);
        }

        return '';
    }

    /**
     * Vrátí / nastaví číslo občanského průkazu.
     */
    public function typDokladuTotoznosti(?string $typDokladu = null): string
    {
        if ($typDokladu !== null) {
            self::zalogujZmenuOsobnichUdaju(
                $this->id(),
                [Sql::TYP_DOKLADU_TOTOZNOSTI => $typDokladu],
                [Sql::TYP_DOKLADU_TOTOZNOSTI => $this->r[Sql::TYP_DOKLADU_TOTOZNOSTI] ?? null],
            );
            dbQuery('
        UPDATE uzivatele_hodnoty
        SET typ_dokladu_totoznosti=$0
        WHERE id_uzivatele=' . $this->r['id_uzivatele'],
                [
                    0 => $typDokladu,
                ],
            );

            return $typDokladu;
        }

        return $this->r[Sql::TYP_DOKLADU_TOTOZNOSTI] ?? '';
    }

    /**
     * Vrátí / nastaví státní občanství (volný text, např. "CZE", "SVK").
     */
    public function statniObcanstvi(?string $statniObcanstvi = null): string
    {
        if ($statniObcanstvi !== null) {
            $statniObcanstvi = trim($statniObcanstvi);
            self::zalogujZmenuOsobnichUdaju(
                $this->id(),
                [Sql::STATNI_OBCANSTVI => $statniObcanstvi],
                [Sql::STATNI_OBCANSTVI => $this->r[Sql::STATNI_OBCANSTVI] ?? null],
            );
            dbQuery(
                'UPDATE uzivatele_hodnoty SET statni_obcanstvi = $0 WHERE id_uzivatele = ' . $this->r[Sql::ID_UZIVATELE],
                [0 => $statniObcanstvi],
            );
            $this->r[Sql::STATNI_OBCANSTVI] = $statniObcanstvi;

            return $statniObcanstvi;
        }

        return trim((string)($this->r[Sql::STATNI_OBCANSTVI] ?? ''));
    }

    /**
     * Rozpozná, jestli volně psané "státní občanství" znamená ČR. Pole je volný text a reálná data
     * obsahují spoustu variant ("ČR", "CZ", "CZE", "České", "Česká Republika", "Čech", …).
     *
     * Pozor na diakritiku: "ČR"/"ČT" (s háčkem) je jednoznačně české, ale "CR"/"CT" (bez háčku)
     * jsou dvojznačné (CR = ISO kód Kostariky) → ty za české nebereme. Proto krátký tvar "čr"/"čt"
     * matchujeme S diakritikou; jednoznačné kódy a slovní tvary až po odstranění diakritiky.
     */
    public static function jeCeskeObcanstvi(?string $obcanstvi): bool
    {
        $orezane = mb_strtolower(trim((string)$obcanstvi));
        if ($orezane === '') {
            return false;
        }
        // dvojznačné zkratky bereme za české jen s háčkem ("čt" = běžný překlep "čr")
        if (in_array($orezane, ['čr', 'čt'], true)) {
            return true;
        }
        $bezDiakritiky = mb_strtolower(removeDiacritics($orezane));
        // jednoznačné kódy, které žádný cizí stát nepoužívá
        if (in_array($bezDiakritiky, ['cz', 'cze'], true)) {
            return true;
        }
        // slovní tvary: "ceska/ceske/cesky/cesko/ceska republika", "cechy/cech", "czech/czechia/czech republic"
        foreach (['cesk', 'cech', 'czech'] as $prefix) {
            if (str_starts_with($bezDiakritiky, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Je účastník cizinec? = má vyplněné občanství, které není české (viz jeCeskeObcanstvi()).
     * Prázdné občanství = nevíme → nepovažujeme za cizince (aby to nehlásilo false-positive
     * u nevyplněných záznamů; skutečná hodnota se doplní importem ubytování).
     */
    public function jeCizinec(): bool
    {
        $obcanstvi = $this->statniObcanstvi();

        return $obcanstvi !== '' && !self::jeCeskeObcanstvi($obcanstvi);
    }

    /**
     * Vrátí datum narození uživatele jako DateTime
     */
    public function datumNarozeni(): DateTimeCz
    {
        if ((int) $this->r['datum_narozeni']) { // hack, neplatný formát je '0000-00-00'
            return new DateTimeCz($this->r['datum_narozeni']);
        }

        return new DateTimeCz('0001-01-01');
    }

    /**
     * Přidá uživateli roli (posadí uživatele na roli)
     */
    public function pridejRoli(
        int $idRole,
        self $posadil,
    ): bool {
        if ($this->maRoli($idRole)) {
            return false;
        }

        $novaPrava = dbOneArray('SELECT id_prava FROM prava_role WHERE id_role = $0', [$idRole]);

        if ($this->maPravo(Pravo::UNIKATNI_ROLE) && in_array(Pravo::UNIKATNI_ROLE, $novaPrava, true)) {
            throw new Chyba('Uživatel už má jinou unikátní roli.');
        }

        // Default false pro případ souběhu: když roli mezitím přidá jiný request,
        // INSERT skončí DbDuplicateEntryException a níže ji jen spolkneme – proměnná
        // pak nesmí zůstat neinicializovaná, jinak by `return` spadl na TypeError.
        $roleNovePridana = false;
        try {
            $result = dbQuery(
                'INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil)
            VALUES ($1, $2, $3)',
                [$this->id(), $idRole, $posadil->id()],
            );
            $roleNovePridana = dbAffectedOrNumRows($result) > 0;
            if ($roleNovePridana) {
                $this->zalogujZmenuRole($idRole, $posadil->id(), self::POSAZEN);
            }
        } catch (DbDuplicateEntryException $dbDuplicateEntryException) {
            // roli už má, všechno OK (nechceme INSERT IGNORE protože to by zamlčelo i neexistující roli)
        }

        $this->aktualizujPrava();

        $this->finance()->prepoctiSlevuNaJednuAktivitu();

        return $roleNovePridana;
    }

    /**
     * Vrátí profil uživatele pro DrD
     */
    public function drdProfil()
    {
        return $this->medailonek()
            ? $this->medailonek()->drd()
            : null;
    }

    /**
     * @return array pole "titulů" u organizátora DrD
     */
    public function drdTituly()
    {
        $tituly = ['Pán Jeskyně', 'vypravěč'];
        if ($this->maPravo(Pravo::TITUL_ORGANIZATOR)) {
            $tituly[] = 'organizátor GC';
        }

        return $tituly;
    }

    /**
     * @return Finance finance daného uživatele
     */
    public function finance(): Finance
    {
        // pokud chceme finance poprvé, spočteme je a uložíme
        if (! $this->finance) {
            $this->finance = new Finance(
                $this,
                (float) $this->r[Sql::ZUSTATEK],
                $this->systemoveNastaveni,
            );
        }

        return $this->finance;
    }

    /**
     * Vrátí objekt Náhled s fotkou uživatele nebo null. AVIF má přednost před originálem, který vedle něj zůstal po
     * převodu (`glob` řadí podle abecedy, takže `.JPG` by šel před `.avif`). Soubor, který nejde přečíst (třeba starý
     * z FTP se špatnými právy), přeskočí, jako by nebyl: Náhled by na něm vyhodil výjimku a s ní celou stránku.
     */
    public function fotka(): ?Nahled
    {
        $soubory = glob(ZpracovaneObrazky::adresarFotekUzivatelu() . '/' . $this->id() . '.*') ?: [];
        usort(
            $soubory,
            static fn (string $prvni, string $druhy): int => str_ends_with(strtolower($druhy), '.avif') <=> str_ends_with(strtolower($prvni), '.avif'),
        );
        foreach ($soubory as $soubor) {
            if (in_array(strtolower(pathinfo($soubor, PATHINFO_EXTENSION)), ZpracovaneObrazky::PRIPONY_FOTEK_UZIVATELU, true) && is_readable($soubor)) {
                return Nahled::zeSouboru($soubor);
            }
        }

        return null;
    }

    /**
     * Vrátí objekt Náhled s fotkou uživatele nebo výchozí fotku
     */
    public function fotkaAuto(): Nahled
    {
        return $this->fotka() ?? $this->getVychoziFotka();
    }

    /**
     * Obrázek, který web ukazuje místo fotky, kterou uživatel nenahrál
     */
    public function getVychoziFotka(): Nahled
    {
        if ($this->pohlavi() === Pohlavi::ZENA_KOD) {
            return Nahled::zeSouboru(WWW . '/soubory/styl/fotka-holka.avif');
        }

        return Nahled::zeSouboru(WWW . '/soubory/styl/fotka-kluk.avif');
    }

    /**
     * Odhlásí uživatele z aktuálního ročníku GameConu, včetně všech předmětů a
     * aktivit.
     *
     * @todo Vyřešit, jak naložit s nedostaveními se na aktivity a podobně (např.
     * při počítání zůstatků a různých jiných administrativních úkolech to toho
     * uživatele může přeskakovat či ignorovat, atd…). Jmenovité problémy:
     * - platby (pokud ho vynecháme při přepočtu zůstatku, přijde o love)
     * @todo Při odhlášení z GC pokud jsou zakázané rušení nákupů může být též problém (k zrušení dojde)
     */
    public function odhlasZGc(
        string $zdrojOdhlaseni,
        self $odhlasujici,
        ?Zaznamnik $zaznamnik = null,
        bool $odeslatMailPokudSeNeodhlasilSam = true,
    ): bool {
        if (! $this->gcPrihlasen()) {
            return false;
        }

        $hlaskyVeTretiOsobe = $this->id() !== $odhlasujici->id();
        if ($this->gcPritomen()) {
            throw new Chyba($hlaskyVeTretiOsobe ? "Účastník '{$odhlasujici->jmenoNick()}' už prošel infopultem, odhlášení není možné." : 'Už jsi prošel infopultem, odhlášení není možné.');
        }

        foreach ($this->aktivityRyzePrihlasene() as $aktivita) {
            $aktivita->odhlas(
                $this,
                $odhlasujici,
                $zdrojOdhlaseni,
                Aktivita::NEPOSILAT_MAILY_SLEDUJICIM | Aktivita::ODEMKNI_TYM_ODHLASENIM, /* nechceme posílat maily sledujícím, že se uvolnilo místo */
            );
        }

        foreach ($this->aktivitySledovane() as $aktivita) {
            $aktivita->odhlasSledujiciho(
                $this,
                $odhlasujici
            );
        }

        // finální odebrání role "registrován na GC"
        $this->odeberRoli(Role::PRIHLASEN_NA_LETOSNI_GC, $odhlasujici);
        // zrušení nákupů (až po použití dejShop a ubytovani).
        // Jídlo a ubytování po jejich uzávěrce už zrušit nelze – zůstávají naúčtované.
        $this->shop()->zrusZrusitelneLetosniObjednavky($zdrojOdhlaseni);

        try {
            $this->informujOOdhlaseni($odhlasujici, $zaznamnik, $odeslatMailPokudSeNeodhlasilSam);
        } catch (Throwable $throwable) {
            trigger_error($throwable->getMessage() . '; ' . $throwable->getTraceAsString(), E_USER_WARNING);
        }

        $this->otoc();

        return true;
    }

    private function informujOOdhlaseni(
        self $odhlasujici,
        ?Zaznamnik $zaznamnik,
        bool $odeslatMailPokudSeNeodhlasilSam,
    ) {
        // odeslání upozornění, pokud u nás má peníze
        if (($celkemLetosPoslal = $this->finance()->sumaPlateb()) > 0) {
            $mailOdhlasilAlePlatil = $this->mailOdhlasilAlePlatil($celkemLetosPoslal, $odhlasujici);
            if ($zaznamnik) {
                $zaznamnik->uchovejZEmailu($mailOdhlasilAlePlatil);
            } else {
                $mailOdhlasilAlePlatil->odeslat();
            }
        }
        if ($prehledObjednavek = $this->shop()->prehledObjednavekProInfopult()) {
            $mailMelObjednavky = $this->mailZeBylOdhlasenAMelObjednavky($prehledObjednavek, $odhlasujici);
            if ($zaznamnik) {
                $zaznamnik->uchovejZEmailu($mailMelObjednavky);
            } else {
                if ($this->systemoveNastaveni->poslatMailZeBylOdhlasenAMelUbytovani()) {
                    $mailMelObjednavky->odeslat();
                }
            }
        }
        if ($odeslatMailPokudSeNeodhlasilSam && $this->id() !== $odhlasujici->id()) {
            $puvodniCasovyLimit = (int) ini_get('max_execution_time');
            set_time_limit(30); // pro jistotu
            try {
                $mailZeBylOdhlasen = $this->mailZeBylOdhlasen();
                // tento mail necheme zastavovat v záznamníku
                $mailZeBylOdhlasen->odeslat();
            } finally {
                // PHP keeps the last limit set for the rest of the process, so give back what the caller had.
                set_time_limit($puvodniCasovyLimit);
            }
        }
    }

    private function mailOdhlasilAlePlatil(
        float $celkemLetosPoslal,
        self $odhlasujici,
    ): GcMail {
        return (new EmailoveSablony($this->systemoveNastaveni))
            ->vytvorMail(KodEmailoveSablonyEnum::INFO_ODHLASIL_ALE_PLATIL, [
                'jmeno_nick'   => (string)$this->jmenoNick(),
                'id_uzivatele' => $this->id(),
                'odhlaseni'    => $this->popisOdhlaseni($odhlasujici),
                'castka'       => Finance::formatujCastku($celkemLetosPoslal),
            ])
            ->adresat('info@gamecon.cz');
    }

    /**
     * @param string[] $prehledObjednavek řádky souhrnu objednávek (ubytování, jídlo, trička…)
     */
    private function mailZeBylOdhlasenAMelObjednavky(
        array $prehledObjednavek,
        self $odhlasujici,
    ): GcMail {
        return (new EmailoveSablony($this->systemoveNastaveni))
            ->vytvorMail(KodEmailoveSablonyEnum::INFO_ODHLASIL_MEL_OBJEDNAVKY, [
                'jmeno_nick'   => (string)$this->jmenoNick(),
                'id_uzivatele' => $this->id(),
                'odhlaseni'    => $this->popisOdhlaseni($odhlasujici),
                'objednavky'   => implode('<br>', $prehledObjednavek),
            ])
            ->adresat('info@gamecon.cz');
    }

    private function popisOdhlaseni(self $odhlasujici): string
    {
        return $this->id() === $odhlasujici->id()
            ? 'se odhlásil'
            : 'byl odhlášen';
    }

    private function mailZeBylOdhlasen(): GcMail
    {
        $nejblizsiHromadneOdhlasovaniKdy = DateTimeGamecon::nejblizsiVlnaKdy(
            $this->systemoveNastaveni,
            $this->systemoveNastaveni->ted(),
        );

        $sablony = new EmailoveSablony($this->systemoveNastaveni);
        $jazyk   = $sablony->jazykProUcet(KodEmailoveSablonyEnum::ODHLASENI_Z_GAMECONU, $this);

        return $sablony
            ->vytvorMail(KodEmailoveSablonyEnum::ODHLASENI_Z_GAMECONU, [
                'a'          => $this->koncovkaDlePohlavi('a'),
                'dalsi_vlna' => $jazyk === Jazyk::CESTINA
                    ? $nejblizsiHromadneOdhlasovaniKdy->formatCasStandard()
                    : (string)DatumVJazyce::podleFormatuZeSablony($nejblizsiHromadneOdhlasovaniKdy, 'FORMAT_ZACATEK_UDALOSTI', $jazyk),
            ], $jazyk)
            ->adresat($this->mail());
    }

    /**
     * @return Aktivita[]
     */
    public function organizovaneAktivity(?int $rok = null): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();

        return Aktivita::zFiltru(
            systemoveNastaveni: $this->systemoveNastaveni,
            filtr: [
                FiltrAktivity::ROK         => $rok,
                FiltrAktivity::ORGANIZATOR => $this->id(),
            ],
            razeni: [AkceSeznamSqlStruktura::ZACATEK],
        );
    }

    /**
     * @return Aktivita[]
     */
    public function aktivityRyzePrihlasene(?int $rok = null): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();

        $ids = dbOneArray(<<<SQL
SELECT akce_prihlaseni.id_akce
FROM akce_prihlaseni
JOIN akce_seznam ON akce_prihlaseni.id_akce = akce_seznam.id_akce
WHERE akce_prihlaseni.id_uzivatele = $1
AND akce_prihlaseni.id_stavu_prihlaseni = $2
AND akce_seznam.rok = $3
SQL,
            [$this->id(), StavPrihlaseni::PRIHLASEN, $rok],
        );

        return Aktivita::zIds($ids, $this->systemoveNastaveni);
    }

    /**
     * @return Aktivita[]
     */
    public function aktivitySledovane(?int $rok = null): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();

        $ids = dbOneArray(<<<SQL
SELECT akce_prihlaseni_spec.id_akce
FROM akce_prihlaseni_spec
JOIN akce_seznam ON akce_prihlaseni_spec.id_akce = akce_seznam.id_akce
WHERE akce_prihlaseni_spec.id_uzivatele = $1
AND akce_prihlaseni_spec.id_stavu_prihlaseni = $2
AND akce_seznam.rok = $3
SQL,
            [$this->id(), StavPrihlaseni::SLEDUJICI, $rok],
        );

        return Aktivita::zIds($ids, $this->systemoveNastaveni);
    }

    /**
     * @return Aktivita[]
     */
    public function zapsaneAktivity(?int $rok = null): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();

        $ids = dbOneArray(<<<SQL
SELECT akce_prihlaseni.id_akce
FROM akce_prihlaseni
JOIN akce_seznam ON akce_prihlaseni.id_akce = akce_seznam.id_akce
WHERE akce_prihlaseni.id_uzivatele = $1
AND akce_seznam.rok = $2
SQL,
            [$this->id(), $rok],
        );

        return Aktivita::zIds($ids);
    }

    /**
     * @return Aktivita[]
     */
    public function aktivityNaKtereDorazil(int $rok): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();
        $ids = dbOneArray(<<<SQL
SELECT akce_prihlaseni.id_akce
FROM akce_prihlaseni
JOIN akce_seznam ON akce_prihlaseni.id_akce = akce_seznam.id_akce
WHERE akce_prihlaseni.id_uzivatele = $1
    AND akce_prihlaseni.id_stavu_prihlaseni IN ($2)
    AND akce_seznam.rok = $3
SQL,
            [
                1 => $this->id(),
                2 => [StavPrihlaseni::PRIHLASEN_A_DORAZIL, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK],
                3 => $rok,
            ],
        );

        return Aktivita::zIds($ids);
    }

    /**
     * @return Aktivita[]
     */
    public function aktivityNaKtereNedorazil(int $rok): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();
        $ids = dbOneArray(<<<SQL
SELECT akce_prihlaseni_spec.id_akce
FROM akce_prihlaseni_spec
JOIN akce_seznam ON akce_prihlaseni_spec.id_akce = akce_seznam.id_akce
WHERE akce_prihlaseni_spec.id_uzivatele = $1
  AND akce_prihlaseni_spec.id_stavu_prihlaseni = $2
AND akce_seznam.rok = $3
SQL,
            [
                1 => $this->id(),
                2 => StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL,
                3 => $rok,
            ],
        );

        return Aktivita::zIds($ids);
    }

    /**
     * @return Aktivita[]
     */
    public function aktivityKterePozdeZrusil(int $rok): array
    {
        $rok ??= $this->systemoveNastaveni->rocnik();
        $ids = dbOneArray(<<<SQL
SELECT akce_prihlaseni_spec.id_akce
FROM akce_prihlaseni_spec
JOIN akce_seznam ON akce_prihlaseni_spec.id_akce = akce_seznam.id_akce
WHERE akce_prihlaseni_spec.id_uzivatele = $1
  AND akce_prihlaseni_spec.id_stavu_prihlaseni = $2
AND akce_seznam.rok = $3
SQL,
            [
                1 => $this->id(),
                2 => StavPrihlaseni::POZDE_ZRUSIL,
                3 => $rok,
            ],
        );

        return Aktivita::zIds($ids);
    }

    /**
     * „Odjede“ uživatele z GC
     */
    public function gcOdjed(self $editor)
    {
        if (! $this->gcPritomen()) {
            throw new Chyba('Uživatel není přítomen na GC');
        }
        $this->pridejRoli(Role::ODJEL_Z_LETOSNIHO_GC, $editor);
    }

    /**
     * Opustil uživatel GC?
     */
    public function gcOdjel(?int $rocnik = null): bool
    {
        if ($rocnik === null || $rocnik === $this->systemoveNastaveni->rocnik()) {
            if (! $this->gcPritomen()) {
                return false; // ani nedorazil, nemohl odjet
            }

            return $this->maRoli(Role::ODJEL_Z_LETOSNIHO_GC);
        }

        return $this->maRoli(Role::odjelZRocniku($rocnik));
    }

    /**
     * Smí vracet přihlášení, příjezd a odjezd, které někdo na infopultu odklikl omylem. Jen šéf infopultu, ať se to
     * nestane omylem znovu (Trello 961).
     */
    public function isOpravnenVracetStavNaGc(): bool
    {
        return $this->jeSefInfopultu();
    }

    /**
     * Vrátí „Odjel z GC“, účastník je zase přítomen
     */
    public function gcZrusOdjezd(self $editor): void
    {
        $this->zkontrolujZeEditorJeOpravnenVracetStavNaGc($editor);
        if (! $this->gcOdjel()) {
            throw new Chyba('Uživatel z GC neodjel, není co vracet');
        }
        $this->odeberRoli(Role::ODJEL_Z_LETOSNIHO_GC, $editor);
    }

    /**
     * Vrátí „Přijel a Dát materiály“, účastník je zase jen přihlášen. Odjezd se vrací dřív, pořadí kroků zůstane
     * stejné jako cestou tam.
     */
    public function gcZrusPrijezd(self $editor): void
    {
        $this->zkontrolujZeEditorJeOpravnenVracetStavNaGc($editor);
        if (! $this->gcPritomen()) {
            throw new Chyba('Uživatel na GC nepřijel, není co vracet');
        }
        if ($this->gcOdjel()) {
            throw new Chyba('Uživatel už z GC odjel, nejdřív vrať odjezd');
        }
        $this->odeberRoli(Role::PRITOMEN_NA_LETOSNIM_GC, $editor);
    }

    /**
     * Vrátí „Přihlásit“, jen dokud na přihlášení nic nevisí (@see getPrekazkyZruseniPrihlaseni()), takže zmizí beze
     * stopy a účastníkovi nepřijde žádný mail. Jinak je to odhlášení z GC (@see odhlasZGc()), a to patří správci financí.
     */
    public function gcZrusPrihlaseni(self $editor): void
    {
        $this->zkontrolujZeEditorJeOpravnenVracetStavNaGc($editor);
        if (! $this->gcPrihlasen()) {
            throw new Chyba('Uživatel není přihlášen na GC, není co vracet');
        }
        if ($this->gcPritomen()) {
            throw new Chyba('Uživatel už prošel infopultem, nejdřív vrať příjezd');
        }
        $prekazky = $this->getPrekazkyZruseniPrihlaseni();
        if ($prekazky !== []) {
            throw new Chyba(sprintf(
                'Uživatel už má letos %s, přihlášení nejde jen tak vrátit. Odhlásit z GC ho může správce financí.',
                implode(', ', $prekazky),
            ));
        }
        $this->odeberRoli(Role::PRIHLASEN_NA_LETOSNI_GC, $editor);
    }

    /**
     * Co na letošním přihlášení visí: aktivity v jakémkoli stavu (i sledované, pozdě zrušené, nedorazil), aktivity,
     * které vede (vypravěč přihlášený z webu není omyl infopultu), objednávky a platby. Platby proto, že odhlášení
     * plátce hlásí info@ (@see informujOOdhlaseni()).
     *
     * @return list<string> prázdné, když jde přihlášení zrušit beze stopy
     */
    public function getPrekazkyZruseniPrihlaseni(): array
    {
        $parametry = [
            0 => $this->id(),
            1 => $this->systemoveNastaveni->rocnik(),
        ];
        $prekazky = [];
        if (dbOneCol(<<<'SQL'
SELECT EXISTS(
    SELECT 1 FROM akce_prihlaseni
    JOIN akce_seznam ON akce_seznam.id_akce = akce_prihlaseni.id_akce
    WHERE akce_prihlaseni.id_uzivatele = $0 AND akce_seznam.rok = $1
) OR EXISTS(
    SELECT 1 FROM akce_prihlaseni_spec
    JOIN akce_seznam ON akce_seznam.id_akce = akce_prihlaseni_spec.id_akce
    WHERE akce_prihlaseni_spec.id_uzivatele = $0 AND akce_seznam.rok = $1
)
SQL, $parametry)) {
            $prekazky[] = 'aktivity';
        }
        if (dbOneCol(<<<'SQL'
SELECT EXISTS(
    SELECT 1 FROM akce_organizatori
    JOIN akce_seznam ON akce_seznam.id_akce = akce_organizatori.id_akce
    WHERE akce_organizatori.id_uzivatele = $0 AND akce_seznam.rok = $1
)
SQL, $parametry)) {
            $prekazky[] = 'vedené aktivity';
        }
        if (dbOneCol(<<<'SQL'
SELECT EXISTS(SELECT 1 FROM shop_nakupy WHERE id_uzivatele = $0 AND rok = $1)
SQL, $parametry)) {
            $prekazky[] = 'objednávky';
        }
        if (dbOneCol(<<<'SQL'
SELECT EXISTS(SELECT 1 FROM platby WHERE id_uzivatele = $0 AND rok = $1)
SQL, $parametry)) {
            $prekazky[] = 'platby';
        }

        return $prekazky;
    }

    private function zkontrolujZeEditorJeOpravnenVracetStavNaGc(self $editor): void
    {
        if (! $editor->isOpravnenVracetStavNaGc()) {
            throw new Chyba('Vracet přihlášení, příjezd nebo odjezd účastníka smí jen šéf infopultu');
        }
    }

    /**
     * Je uživatel přihlášen na aktuální GC?
     */
    public function gcPrihlasen(): bool
    {
        return $this->maRoli(Role::PRIHLASEN_NA_LETOSNI_GC);
    }

    public function zkontrolujGcPrihlasen(
        bool $hlaskyVeTretiOsobe = false)
    {
        if (! $this->gcPrihlasen()) {
            throw new Chyba(($hlaskyVeTretiOsobe ? 'Uživatel ' . $this->jmenoVolitelnyNick() . ' ' : '') . hlaska($hlaskyVeTretiOsobe ? 'neniPrihlasenNaGc' : 'nejsiPrihlasenNaGc'));
        }
    }

    /**
     * Příhlásí uživatele na GC
     */
    public function gcPrihlas(self $editor)
    {
        // TODO: kontrola probíhá už v pridejRoli, oddělat všechny tyhle kontroly
        if ($this->gcPrihlasen()) {
            return;
        }

        $this->pridejRoli(Role::PRIHLASEN_NA_LETOSNI_GC, $editor);
    }

    /** Prošel uživatel infopultem, dostal materiály a je nebo byl přítomen na aktuálím
     *  GC? */
    public function gcPritomen(?int $rocnik = null): bool
    {
        return $this->maRoli(Role::pritomenNaRocniku($rocnik ?? $this->systemoveNastaveni->rocnik()));
    }

    public function maZkontrolovaneUdaje(?int $rocnik = null): bool
    {
        return $this->maRoli(Role::zkontrolovaneUdaje($rocnik ?? $this->systemoveNastaveni->rocnik()));
    }

    public function nastavZkontrolovaneUdaje(
        self $editor,
        bool $udajeZkontrolovane = true,
    ): bool {
        if ($udajeZkontrolovane) {
            return $this->pridejRoli(Role::ZKONTROLOVANE_UDAJE_NA_LETOSNIM_GC, $editor);
        }

        return $this->odeberRoli(Role::ZKONTROLOVANE_UDAJE_NA_LETOSNIM_GC, $editor);
    }

    /**
     * Nastaví nové heslo (pouze setter)
     *
     * @param string $zdroj odkud změna přišla, do logu změn osobních údajů (viz zalogujZmenuOsobnichUdaju)
     */
    public function heslo(string $noveHeslo, string $zdroj = '')
    {
        if (PASSWORD_DEFAULT === PASSWORD_BCRYPT && strlen($noveHeslo) > 72) {
            /*
             * https://www.php.net/manual/en/function.password-hash.php#refsect1-function.password-hash-parameters
             */
            throw new Chyba('Heslo nemůže být kvůli technikým omezením delší než 72 znaků');
        }
        $novyHash = password_hash($noveHeslo, PASSWORD_DEFAULT);
        self::zalogujZmenuOsobnichUdaju(
            $this->id(),
            [Sql::HESLO_MD5 => $novyHash],
            [Sql::HESLO_MD5 => $this->r[Sql::HESLO_MD5] ?? null],
            zdroj: $zdroj,
        );
        // Odhlásí i prohlížeč, ve kterém se heslo obnovuje: přihlásí se novým.
        $this->zmenRazitkoPrihlaseni(ponechatTotoZarizeni: false, sloupce: [Sql::HESLO_MD5 => $novyHash]);
    }

    /**
     * @return int[] roky, kdy byl přihlášen na GC
     */
    public function historiePrihlaseni(): array
    {
        if (! isset($this->historiePrihlaseni)) {
            $ucast = Role::TYP_UCAST;
            $prihlasen = Role::VYZNAM_PRIHLASEN;
            $q = dbQuery(<<<SQL
SELECT role.rocnik_role
FROM uzivatele_role
JOIN role_seznam AS role
    ON uzivatele_role.id_role = role.id_role
WHERE uzivatele_role.id_uzivatele = $0
    AND role.typ_role = '{$ucast}'
    AND role.vyznam_role = '{$prihlasen}'
SQL,
                [$this->id()]);
            $rokyWrapped = mysqli_fetch_all($q);
            $roky = array_map(fn (
                $e,
            ) => (int) $e[0], $rokyWrapped);
            $this->historiePrihlaseni = $roky;
        }

        return $this->historiePrihlaseni;
    }

    /**
     * Jméno a příjmení uživatele v běžném (zákonném) tvaru
     */
    public function celeJmeno()
    {
        return trim($this->r[Sql::JMENO_UZIVATELE] . ' ' . $this->r[Sql::PRIJMENI_UZIVATELE]);
    }

    /**
     * Jméno uživatele určené pro veřejný web.
     */
    public function jmenoNaWebu(): string
    {
        return self::jmenoNaWebuZjisti($this->r);
    }

    public function zpusobZobrazeniNaWebu(): ZpusobZobrazeniNaWebu
    {
        return ZpusobZobrazeniNaWebu::zHodnoty($this->r[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU] ?? null);
    }

    /**
     * Jazyk, ve kterém uživatel používá web. Píšou se v něm i e-maily, které jdou mimo jeho request.
     */
    public function jazyk(): Jazyk
    {
        return Jazyk::tryFrom((string)($this->r[Sql::JAZYK] ?? ''))
            ?? Jazyk::vychozi();
    }

    public function nastavJazyk(Jazyk $jazyk): void
    {
        dbQuery(<<<'SQL'
            UPDATE uzivatele_hodnoty SET jazyk = $0 WHERE id_uzivatele = $1
            SQL,
            [0 => $jazyk->value, 1 => $this->id()],
        );
        $this->r[Sql::JAZYK] = $jazyk->value;
    }

    /** Vrátí řetězec s jménem i nickemu uživatele jak se zobrazí např. u
     *  organizátorů aktivit */
    public function jmenoNick(): ?string
    {
        return self::jmenoNickZjisti($this->r);
    }

    /**
     * Novější formát zápisu jména a příjmení uživatele ve tvaru Jméno Příjmení (Nick).
     * Funkce uvažuje možnou absenci nicku.
     */
    public function jmenoVolitelnyNick()
    {
        if ($this->nick()) {
            return $this->celeJmeno() . ' (' . $this->nick() . ')';
        }

        return $this->celeJmeno();
    }

    public function nick(): string
    {
        return strpos($this->r['login_uzivatele'], '@') === false
            ? $this->r['login_uzivatele']
            : '';
    }

    public function nickNeboKrestniJmeno(): string
    {
        return $this->nick()
            ?: $this->krestniJmeno()
                ?: $this->celeJmeno();
    }

    public function krestniJmeno(): string
    {
        return trim($this->r[Sql::JMENO_UZIVATELE]
            ?: '');
    }

    public function prijmeni(): string
    {
        return trim($this->r[Sql::PRIJMENI_UZIVATELE]
            ?: '');
    }

    /**
     * Určuje jméno a nick uživatele z pole odpovídajícího strukturou databázovému
     * řádku z tabulky uzivatel_hodnoty. Pokud vyžadovaná pole chybí, zjistí
     * alespoň co se dá.
     * Slouží pro třídy, které si načítání uživatelské identifikace implementují
     * samy, aby nemusely zbytečně načítat celého uživatele. Pokud je to
     * výkonnostně ok, raději se tomu vyhnout a uživatele načíst.
     */
    public static function jmenoNickZjisti(array $r): ?string
    {
        if (! empty($r[Sql::JMENO_UZIVATELE]) && ! empty($r[Sql::PRIJMENI_UZIVATELE])) {
            $celeJmeno = $r[Sql::JMENO_UZIVATELE] . ' ' . $r[Sql::PRIJMENI_UZIVATELE];
            $jeMail = str_contains($r['login_uzivatele'], '@');
            if ($celeJmeno === $r['login_uzivatele'] || $jeMail) {
                return $celeJmeno;
            }

            return $r[Sql::JMENO_UZIVATELE] . ' „' . $r['login_uzivatele'] . '“ ' . $r[Sql::PRIJMENI_UZIVATELE];
        }

        return $r['login_uzivatele'];
    }

    public static function jmenoNaWebuZjisti(array $r): string
    {
        // mb_trim ořízne i nezlomitelné mezery, trim je nechá a jméno by na webu odskočilo
        $jmeno = mb_trim((string) ($r[Sql::JMENO_UZIVATELE] ?? ''));
        $prijmeni = mb_trim((string) ($r[Sql::PRIJMENI_UZIVATELE] ?? ''));
        $login = mb_trim((string) ($r[Sql::LOGIN_UZIVATELE] ?? ''));
        $nick = str_contains($login, '@') ? '' : $login;
        $celeJmeno = trim($jmeno . ' ' . $prijmeni);

        $zpusob = ZpusobZobrazeniNaWebu::zHodnoty($r[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU] ?? null);

        $zvolene = match ($zpusob) {
            ZpusobZobrazeniNaWebu::JMENO_A_PRIJMENI              => $celeJmeno,
            ZpusobZobrazeniNaWebu::JMENO_S_PREZDIVKOU_A_PRIJMENI => $nick === ''
                ? ''
                : trim(implode(' ', array_filter(
                    [$jmeno, '„' . $nick . '"', $prijmeni],
                    static fn (string $cast) => $cast !== '',
                ))),
            ZpusobZobrazeniNaWebu::POUZE_PREZDIVKA => $nick,
        };

        return $zvolene !== ''
            ? $zvolene
            : ($celeJmeno ?: ($nick ?: $login));
    }

    /**
     * @return array{jmeno: string, nick: string|null, prijmeni: string}
     */
    public static function jmenoNickRozloz(string $jmenoNick): array
    {
        if (preg_match('~^(?<jmeno>[^„]*)„(?<nick>[^“]+)“(?<prijmeni>.*)$~u', $jmenoNick, $matches)) {
            return [
                'jmeno'    => trim($matches['jmeno']),
                'nick'     => trim($matches['nick']),
                'prijmeni' => trim($matches['prijmeni']),
            ];
        }

        $parts = explode(' ', $jmenoNick);
        $prijmeni = trim(array_pop($parts) ?? '');
        $jmeno = implode(' ', array_map('trim', $parts));
        if ($jmeno !== '' && $prijmeni !== '') {
            return [
                'jmeno'    => $jmeno,
                'nick'     => null,
                'prijmeni' => $prijmeni,
            ];
        }

        return [
            'jmeno'    => null,
            'nick'     => $prijmeni, // pokud nemáme jméno a příjmení, tak to považujeme za sólo nick
            'prijmeni' => null,
        ];
    }

    /**
     * Vrátí koncovku "a" pro holky (resp. "" pro kluky)
     *
     * @deprecated use \Uzivatel::koncovkaDlePohlavi instead
     */
    public function koncA(): string
    {
        return ($this->pohlavi() === Pohlavi::ZENA_KOD)
            ? 'a'
            : '';
    }

    /**
     * Vrátí koncovku "a" pro holky (resp. "" pro kluky)
     */
    public function koncovkaDlePohlavi(string $koncovkaProZeny = 'a'): string
    {
        return Pohlavi::koncovkaDlePohlavi($this->pohlavi(), $koncovkaProZeny);
    }

    /**
     * Vrátí primární mailovou adresu uživatele
     */
    public function mail()
    {
        return $this->r['email1_uzivatele'];
    }

    /**
     * @return string[] povinné údaje které chybí
     */
    public function chybejiciUdaje(array $povinneUdaje): array
    {
        $validator = fn (
            string $sloupec,
        ) => trim((string) $this->r[$sloupec] ?? '') === '';

        return array_filter($povinneUdaje, $validator, ARRAY_FILTER_USE_KEY);
    }

    public function maPravo(
        $pravo,
    ): bool {
        return in_array($pravo, $this->prava(), true);
    }

    /**
     * Má aspoň jedno z práv?
     *
     * @param list<int> $prava
     */
    public function maNekterePravo(array $prava): bool
    {
        return array_intersect($prava, $this->prava()) !== [];
    }

    public function maPravoNaPrirazeniRole(int $idRole): bool
    {
        $role = Role::zId($idRole, true);
        if (! $role) {
            return false;
        }

        return $this->maPravoNaZmenuKategorieRole($role->kategorieRole());
    }

    public function maPravoNaZmenuKategorieRole(int $kategorieRole): bool
    {
        return match ($kategorieRole) {
            Role::KATEGORIE_OMEZENA => $this->maRoli(Role::CLEN_RADY),
            Role::KATEGORIE_BEZNA   => true,
            default                 => throw new Gamecon\Role\Exceptions\NeznamaKategorieRole("Kategorie {$kategorieRole} je neznámá"),
        };
    }

    public function maPravoNaPristupDoPrezence(): bool
    {
        return $this->maPravo(Pravo::ADMINISTRACE_PREZENCE);
    }

    public function maPravoNaKostkuZdarma(): bool
    {
        return $this->maPravo(Pravo::KOSTKA_ZDARMA);
    }

    public function maPravoNaPlackuZdarma(): bool
    {
        return $this->maPravo(Pravo::PLACKA_ZDARMA);
    }

    public function maPravoNaUbytovaniZdarma(): bool
    {
        return $this->maPravo(Pravo::UBYTOVANI_ZDARMA);
    }

    public function maPravoNaJidloZdarma(): bool
    {
        return $this->maPravo(Pravo::JIDLO_ZDARMA);
    }

    /**
     * Což taky znamená "Právo na placení až na místě"
     */
    public function maPravoNerusitObjednavky(): bool
    {
        return $this->maPravo(Pravo::NERUSIT_AUTOMATICKY_OBJEDNAVKY);
    }

    public function nemaPravoNaBonusZaVedeniAktivitAniUcastNaTechnicke(): bool
    {
        return $this->maPravo(Pravo::BEZ_BONUSU_ZA_VEDENI_AKTIVIT);
    }

    /**
     * Also counts for technical or part-time worker bonus for participation.
     */
    public function maPravoNaBonusZaVedeniAktivitNeboUcastNaTechnicke(): bool
    {
        return ! $this->nemaPravoNaBonusZaVedeniAktivitAniUcastNaTechnicke();
    }

    public function maPravoNaPoradaniAktivit(): bool
    {
        return $this->maPravo(Pravo::PORADANI_AKTIVIT);
    }

    public function maPravoNaZmenuHistorieAktivit(): bool
    {
        return $this->maPravo(Pravo::ZMENA_HISTORIE_AKTIVIT);
    }

    public function maPravoNaPrihlasovaniNaDosudNeotevrene(): bool
    {
        return $this->maPravo(Pravo::PRIHLASOVANI_NA_DOSUD_NEOTEVRENE);
    }

    public function maPravoNaProvadeniKorekci(): bool
    {
        return $this->maPravo(Pravo::PROVADI_KOREKCE);
    }

    public function jeBrigadnik(): bool
    {
        return $this->maRoli(Role::LETOSNI_BRIGADNIK);
    }

    public function jeZazemi(): bool
    {
        return $this->maRoli(Role::LETOSNI_ZAZEMI);
    }

    public function jeVypravec(): bool
    {
        return $this->maRoli(Role::LETOSNI_VYPRAVEC);
    }

    public function jeOrganizator(): bool
    {
        return Role::obsahujiOrganizatora($this->dejIdsRoli());
    }

    public function jePartner(): bool
    {
        return $this->maRoli(Role::LETOSNI_PARTNER);
    }

    public function jeInfopultak(): bool
    {
        return $this->maRoli(Role::LETOSNI_INFOPULT);
    }

    /**
     * Smí se v adminu přihlásit jako libovolný uživatel ("přepnout se na").
     *
     * Drží-li právo PREPNUTI_NA_UZIVATELE, nebo běžíme na locale: lokální vývoj
     * jede na čerstvě naseedované DB, kde nikomu není přiřazená ročníková role
     * pro přepínání (stejný problém jako na preview, kde ji deploy uděluje
     * příkazem app:grant-switch-user-role-to-devs). Na vlastním stroji vývojáře
     * je plné přepínání bez bezpečnostního rizika, tak ho povolíme rovnou.
     */
    public function muzePrepnoutNaJinehoUzivatele(): bool
    {
        return $this->maPravo(Pravo::PREPNUTI_NA_UZIVATELE) || jsmeNaLocale();
    }

    public function jeHerman(): bool
    {
        return $this->maRoli(Role::LETOSNI_HERMAN);
    }

    /**
     * @return Aktivita|null jestli se uživatel v daném čase neúčastní / neorganizuje
     *                       žádnou aktivitu (případně s výjimkou $ignorovanaAktivita)
     */
    public function maKoliziSJinouAktivitou(
        Aktivita $aktivita,
        ?Aktivita $ignorovanaAktivita = null,
        bool $jenPritomen = false,
    ): ?Aktivita {
        if (! $aktivita->zacatek() || ! $aktivita->konec()) {
            return null;
        }

        return $this->maKoliziSJinouAktivitouVCase($aktivita->zacatek(), $aktivita->konec(), $ignorovanaAktivita, $jenPritomen);
    }

    /**
     * @return Aktivita|null jestli se uživatel v daném čase neúčastní / neorganizuje
     *                       žádnou aktivitu (případně s výjimkou $ignorovanaAktivita)
     */
    public function maKoliziSJinouAktivitouVCase(
        DateTimeInterface $od,
        DateTimeInterface $do,
        ?Aktivita $ignorovanaAktivita = null,
        bool $jenPritomen = false,
    ): ?Aktivita {
        // právo na překrytí aktivit dává volno vždy automaticky
        // TODO zkontrolovat, jestli vlastníci práva dřív měli někdy paralelně i účast nebo jen organizovali a pokud jen organizovali, vyhodit test odsud a vložit do kontroly kdy se ukládá aktivita
        if ($this->maPravo(Pravo::PREKRYVANI_AKTIVIT)) {
            return null;
        }

        if ($kolizniAktivita = $this->dejKolizniAktivitu($this->zapsaneAktivity(), $od, $do, $ignorovanaAktivita, $jenPritomen)) {
            return $kolizniAktivita;
        }

        if ($kolizniAktivita = $this->dejKolizniAktivitu($this->organizovaneAktivity(), $od, $do, $ignorovanaAktivita, $jenPritomen)) {
            return $kolizniAktivita;
        }

        return null;
    }

    /**
     * @param Aktivita[] $aktivity
     */
    private function dejKolizniAktivitu(
        array $aktivity,
        DateTimeInterface $od,
        DateTimeInterface $do,
        ?Aktivita $ignorovanaAktivita,
        bool $jenPritomen,
    ): ?Aktivita {
        $ignorovanaAktivitaId = $ignorovanaAktivita
            ? $ignorovanaAktivita->id()
            : false;
        foreach ($aktivity as $aktivita) {
            if ($ignorovanaAktivitaId === $aktivita->id()) {
                continue;
            }
            $zacatek = $aktivita->zacatek();
            if (! $zacatek) {
                continue;
            }
            $konec = $aktivita->konec();
            if (! $konec) {
                continue;
            }
            /* koliduje, pokud začíná před koncem jiné aktivity a končí po začátku jiné aktivity */
            if ($zacatek < $do && $konec > $od) {
                if ($jenPritomen) {
                    return $aktivita->dorazilJakoCokoliv($this)
                        ? $aktivita
                        : null;
                }

                return $aktivita;
            }
        }

        return null;
    }

    /**
     * Sedí uživatel na dané roli?
     * NEslouží k čekování vlastností uživatele, které obecně řeší práva resp.
     * Uzivatel::maPravo(), skutečně výhradně k správě židlí jako takových.
     *
     * @todo při načítání práv udělat pole místo načítání z DB
     */
    public function maRoli($role): bool
    {
        $idRole = (int) $role;
        if (! $idRole) {
            return false;
        }

        return in_array($idRole, $this->dejIdsRoli(), true);
    }

    public function maRoliClenRady(): bool
    {
        return $this->maRoli(Role::CLEN_RADY);
    }

    public function maRoliSefProgramu(): bool
    {
        return $this->maRoli(Role::SEF_PROGRAMU);
    }

    public function jeSefInfopultu(): bool
    {
        return $this->maRoli(Role::SEF_INFOPULTU);
    }

    /**
     * @return int[]
     */
    public function dejIdsRoli(): array
    {
        if (! isset($this->idsRoli)) {
            $role = dbOneArray('SELECT id_role FROM platne_role_uzivatelu WHERE id_uzivatele = ' . $this->id());
            $this->idsRoli = array_map('intval', $role);
        }

        return $this->idsRoli;
    }

    protected function medailonek(): ?Medailonek
    {
        if (! isset($this->medailonek)) {
            $this->medailonek = Medailonek::zId($this->id()) ?? false;
        }

        return $this->medailonek
            ?: null;
    }

    /**
     * Jestli je jeho mail mrtvý
     *
     * @todo pokud bude výkonově ok, možno zrefaktorovat na třídu mail která bude
     * mít tento atribut
     */
    public function mrtvyMail()
    {
        return $this->r[Sql::MRTVY_MAIL];
    }

    /**
     * Ručně načte práva - neoptimalizovaná varianta, přijatelné pouze pro prasečí
     * řešení, kde si to můžeme dovolit (=reporty)
     */
    public function nactiPrava(): void
    {
        if (isset($this->r['prava'])) {
            return;
        }
        // načtení uživatelských práv
        $idckaPrav = dbFetchAll(
            <<<SQL
            SELECT prava_role.id_prava
            FROM platne_role_uzivatelu
            LEFT JOIN prava_role USING(id_role)
            WHERE platne_role_uzivatelu.id_uzivatele={$this->id()}
            SQL,
        );
        $prava = []; // inicializace nutná, aby nepadala výjimka pro uživatele bez práv
        foreach ($idckaPrav as $r) {
            $prava[] = (int) $r['id_prava'];
        }
        $this->r['prava'] = $prava;
    }

    public function prava(): array
    {
        if (! isset($this->r['prava'])) {
            $this->nactiPrava();
        } elseif (is_string($this->r['prava'])) {
            $this->r['prava'] = self::idsPravZRetezce($this->r['prava']);
        }

        return $this->r['prava'];
    }

    /**
     * @return int[]
     */
    private static function idsPravZRetezce(string $idsOdeleneCarkami): array
    {
        return array_map('intval', array_values(array_filter(explode(',', $idsOdeleneCarkami), 'strlen')));
    }

    public function potvrzeniZakonnehoZastupceOd(): ?DateTimeImmutable
    {
        $potvrzeniOdString = $this->r[Sql::POTVRZENI_ZAKONNEHO_ZASTUPCE];

        return $potvrzeniOdString
            ? new DateTimeImmutable($potvrzeniOdString)
            : null;
    }

    public function potvrzeniZakonnehoZastupceSouborOd(): ?DateTimeImmutable
    {
        $potvrzeniOdString = $this->r[Sql::POTVRZENI_ZAKONNEHO_ZASTUPCE_SOUBOR];

        return $potvrzeniOdString
            ? new DateTimeImmutable($potvrzeniOdString)
            : null;
    }

    /**
     * Datum, kdy infopult evidoval převzatý registrační formulář cizince (NULL = chybí).
     */
    public function formularCizinceOd(): ?DateTimeImmutable
    {
        $formularCizinceOdString = $this->r[Sql::FORMULAR_CIZINCE_OD] ?? null;

        return $formularCizinceOdString
            ? new DateTimeImmutable($formularCizinceOdString)
            : null;
    }

    /**
     * Vrátí přezdívku (nickname) uživatele
     */
    public function login(): string
    {
        return $this->r[Sql::LOGIN_UZIVATELE];
    }

    /**
     * Odhlásí aktuálně přihlášeného uživatele na tomto zařízení, ostatní zůstanou přihlášená.
     */
    public function odhlas(bool $naUvodniStranku = true)
    {
        // Po „Přihlásit se jako“ se odhlašuje ten, kdo sedí u zařízení: session, trvalé přihlášení i JWT tohoto
        // prohlížeče jsou jeho. Uživateli, na kterého se přepnul, odhlášení na jeho zařízeních nic nezruší.
        $odhlasovany = PrepnutiNaUzivatele::zSession()->getPuvodniUzivatel() ?? $this;
        // Než zmizí session: když to selže, odhlášení jde zopakovat.
        TrvalePrihlaseni::zrusNaTomtoZarizeni($_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI] ?? null);
        $a = $odhlasovany->koncovkaDlePohlavi();
        $odhlasovany->smazUlozenyJwtTohotoProhlizece();
        $odhlasovany->odhlasProTed();
        oznameni("Byl{$a} jsi odhlášen{$a}", false);
        if ($naUvodniStranku) {
            back(URL_WEBU);
        }
    }

    /**
     * Ostatní zařízení přijdou o běžící session i o trvalé přihlášení, tohle zůstane přihlášené.
     */
    public function odhlasNaOstatnichZarizenich(): void
    {
        $this->zmenRazitkoPrihlaseni(ponechatTotoZarizeni: true);
    }

    /**
     * Vymění razítko přihlášení, čímž skončí běžící session uživatele, a zruší jeho trvalá přihlášení.
     *
     * @param bool                 $ponechatTotoZarizeni session a trvalé přihlášení tohoto prohlížeče zůstanou
     * @param array<string, mixed> $sloupce              další sloupce zapsané stejným dotazem jako razítko, třeba nové
     *                                                   heslo, aby nevzniklo okno, kdy se starým ještě běží ostatní session
     */
    public function zmenRazitkoPrihlaseni(bool $ponechatTotoZarizeni, array $sloupce = []): void
    {
        $this->pripravZmenuRazitkaPrihlaseni($ponechatTotoZarizeni, $sloupce)();
    }

    /**
     * Zápis {@see self::zmenRazitkoPrihlaseni()} do DB pro toho, kdo ho dělá uvnitř vlastní transakce (sloučení
     * účtů). Co se rollbackem nevrátí (session, cookie, token pro e-shop, data tohoto objektu), udělá až vrácená
     * funkce: volá se po commitu, po rollbacku vůbec.
     *
     * @param array<string, mixed> $sloupce
     *
     * @return \Closure(): void
     */
    public function pripravZmenuRazitkaPrihlaseni(bool $ponechatTotoZarizeni, array $sloupce = []): Closure
    {
        $razitko = randHex(32);
        $novaCookieTohotoZarizeni = null;
        // Razítko i trvalá přihlášení naráz. Přihlášení z cookie čte razítko stejným dotazem jako svůj řádek,
        // takže uvidí buď řádek se starým razítkem (session skončí s dalším požadavkem), nebo ani jedno.
        // Razítko první: zámek řádku uživatele pozdrží trvalé přihlášení heslem ověřeným proti starému
        // razítku, dokud se nezmění, a to pak řádek nezaloží, viz TrvalePrihlaseni::zaloz().
        dbBegin();
        try {
            dbUpdate(Sql::UZIVATELE_HODNOTY_TABULKA, [...$sloupce, Sql::RAZITKO_PRIHLASENI => $razitko], [
                Sql::ID_UZIVATELE => $this->id(),
            ]);
            if ($ponechatTotoZarizeni) {
                $novaCookieTohotoZarizeni = TrvalePrihlaseni::zrusNaOstatnichZarizenich($this->id());
            } else {
                TrvalePrihlaseni::zrusVsude($this->id());
            }
            dbCommit();
        } catch (Throwable $throwable) {
            dbRollback();
            throw $throwable;
        }
        return function () use ($ponechatTotoZarizeni, $sloupce, $razitko, $novaCookieTohotoZarizeni): void {
            $this->r = array_merge($this->r, $sloupce, [Sql::RAZITKO_PRIHLASENI => $razitko]);
            // Session první: nové razítko je už commitnuté, a kdyby cookie nebo token pro e-shop selhaly,
            // zůstane tomuto zařízení aspoň ona.
            $totoZarizeniZustava = $ponechatTotoZarizeni
                && (int) ($_SESSION[self::UZIVATEL]['id_uzivatele'] ?? 0) === $this->id();
            if ($totoZarizeniZustava) {
                $_SESSION[self::UZIVATEL][self::SESSION_RAZITKO_PRIHLASENI] = $razitko;
            }
            if ($novaCookieTohotoZarizeni !== null) {
                TrvalePrihlaseni::posliCookie($novaCookieTohotoZarizeni);
            }
            // Po „Přihlásit se jako“ nese tento prohlížeč JWT toho, kdo se přepnul, token uživatele by mu ho přepsal.
            if ($totoZarizeniZustava && ! PrepnutiNaUzivatele::zSession()->isPrepnuto()) {
                // Nový token pro e-shop přepíše uložený, kopie z ostatních zařízení s ním už nesedí.
                self::generateJwtToken($this);
            } else {
                deleteStoredJwtForUser($this);
            }
        };
    }

    /**
     * Uložený token pro e-shop je jeden na uživatele a patří zařízení, které se přihlásilo poslední. Je-li to
     * tento prohlížeč, odhlášení ho smaže, jinak by kopie jeho cookie s uloženým seděla dál. Token jiného
     * zařízení zůstane, smazat ho by odhlásilo e-shop tam.
     */
    private function smazUlozenyJwtTohotoProhlizece(): void
    {
        $jwtProhlizece = $_COOKIE['gamecon_jwt'] ?? null;
        if (! is_string($jwtProhlizece) || $jwtProhlizece === '') {
            return;
        }
        try {
            $ulozenyJwt = (string) getJwtForUser($this);
        } catch (Throwable $throwable) {
            // Uložený token se nepodařilo přečíst (kernel Symfony, soubor s tokenem). Odhlášení kvůli tomu
            // nesmí skončit chybou: session by zůstala a každý další pokus by dopadl stejně.
            error_log('Uložený JWT se při odhlášení nepodařilo přečíst: ' . $throwable->getMessage());

            return;
        }
        if (hash_equals($ulozenyJwt, $jwtProhlizece)) {
            deleteStoredJwtForUser($this);
        }
    }

    /**
     * Odhlásí aktuálně přihlášeného uživatele
     *
     * @param bool $smazatJwt false nechá JWT, když uživatel u zařízení nesedí (přepnul se na něj někdo jiný)
     */
    private function odhlasProTed(bool $smazatJwt = true): void
    {
        if (! session_id()) {
            session_start();
        }
        session_destroy();
        if ($smazatJwt) {
            // Jen kopii tohoto prohlížeče, o uložený token se stará smazUlozenyJwtTohotoProhlizece().
            deleteJwtCookie();
        }
    }

    private static function generateJwtToken(
        self $uzivatel,
    ): void {
        $jwtToken = generateJwtForUser($uzivatel);
        setJwtCookie($jwtToken);
    }

    /**
     * Odpojí od session uživatele na indexu $klic
     */
    public static function odhlasKlic(string $klic): void
    {
        if (! session_id()) {
            session_start();
        }
        unset($_SESSION[$klic]);
    }

    /**
     * Odebere uživatele z příjemců pravidelných mail(er)ů
     */
    public function odhlasZMaileru()
    {
        $id = $this->id();
        dbQueryS('UPDATE uzivatele_hodnoty SET nechce_maily = NOW() WHERE id_uzivatele = $1', [$id]);
    }

    /**
     * @return bool jestli uživatel organizuje danou aktivitu nebo ne
     */
    public function organizuje(Aktivita $a): bool
    {
        if (! isset($this->organizovaneAktivityIds[$a->rok()])) {
            $this->organizovaneAktivityIds[$a->rok()] = dbOneIndex(<<<SQL
                SELECT akce_seznam.id_akce
                FROM akce_organizatori
                JOIN akce_seznam
                    ON akce_seznam.id_akce = akce_organizatori.id_akce AND akce_seznam.rok = {$a->rok()}
                WHERE akce_organizatori.id_uzivatele = {$this->id()}
                SQL,
            );
        }

        return isset($this->organizovaneAktivityIds[$a->rok()][$a->id()]);
    }

    /**
     * Vrátí medailonek vypravěče: HTML textu o sobě v jazyce stránky, jinak v tom druhém (@see TextOSobe)
     */
    public function oSobe()
    {
        return $this->medailonek()
            ? $this->medailonek()->oSobe()
            : null;
    }

    /**
     * Text o sobě česky i anglicky; null, když uživatel medailonek nemá
     */
    public function getTextOSobe(): ?TextOSobe
    {
        return $this->medailonek()?->getTextOSobe();
    }

    /**
     * Otočí (znovunačte, přihlásí a odhlásí, ...) uživatele
     */
    public function otoc(): void
    {
        if (PHP_SAPI === 'cli') {
            $this->r = self::zId($this->id())->r;

            return;
        }

        if (! $this->klic) {
            return; // uživatel nebyl přihlášen
        }
        $id = $this->id();
        $klic = $this->klic;
        // máme obnovit starou proměnnou pro id uživatele (otáčíme aktuálně přihlášeného uživatele)?
        $sesssionObnovit = (isset($_SESSION['id_uzivatele']) && $_SESSION['id_uzivatele'] === $this->id());
        $idPrepnutoZ = $razitkoPrepnutoZ = $razitko = $idTrvalehoPrihlaseni = null;
        if ($klic === self::UZIVATEL) { // pokud je klíč default, zničíme celou session
            // kdo se na uživatele přepnul, sedí u zařízení dál
            $idPrepnutoZ = PrepnutiNaUzivatele::zSession()->getIdPuvodnihoUzivatele();
            $razitkoPrepnutoZ = PrepnutiNaUzivatele::zSession()->getRazitkoPuvodnihoUzivatele();
            // Jak se tento prohlížeč přihlásil, otočení nemění. Razítko z DB, které vezme prihlasId(), by přihlásilo
            // znovu session, kterou mezitím odhlásilo jiné zařízení.
            $razitko = $_SESSION[self::UZIVATEL][self::SESSION_RAZITKO_PRIHLASENI] ?? null;
            $idTrvalehoPrihlaseni = $_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI] ?? null;
            // ponech případnou cookie pro trvalé přihášení
            $this->odhlasProTed(smazatJwt: $idPrepnutoZ === null);
        } else { // pokud je speciální, pouze přemažeme položku v session
            self::odhlasKlic($klic);
        }
        $u = self::prihlasId($id, $klic, vytvoritJwt: $idPrepnutoZ === null);
        if ($klic === self::UZIVATEL) {
            self::obnovPrihlaseni($razitko, $idTrvalehoPrihlaseni);
        }
        if ($idPrepnutoZ !== null) {
            PrepnutiNaUzivatele::zSession()->zaznamenej($idPrepnutoZ, $razitkoPrepnutoZ);
        }
        $this->r = $u->r;
        if ($sesssionObnovit) {
            $_SESSION['id_uzivatele'] = $this->id();
        }
    }

    /**
     * Vrátí timestamp začátku posledního bloku kdy uživatel má aktivitu
     */
    public function posledniBlok(): ?string
    {
        $cas = dbOneCol(<<<SQL
            SELECT MAX(a.zacatek)
            FROM akce_seznam a
            JOIN akce_prihlaseni p USING(id_akce)
            WHERE p.id_uzivatele = {$this->id()} AND a.rok = {$this->systemoveNastaveni->rocnik()}
            SQL,
        );

        return $cas;
    }

    /**
     * Vrátí / nastaví poznámku uživatele
     */
    public function poznamka($poznamka = null)
    {
        if (isset($poznamka)) {
            self::zalogujZmenuOsobnichUdaju(
                $this->id(),
                [Sql::POZNAMKA => $poznamka],
                [Sql::POZNAMKA => $this->r[Sql::POZNAMKA] ?? null],
            );
            dbQueryS('UPDATE uzivatele_hodnoty SET poznamka = $1 WHERE id_uzivatele = $2', [$poznamka, $this->id()]);
            $this->otoc();

            return $poznamka;
        }

        return $this->r['poznamka'];
    }

    public function balicekHtml(): string
    {
        if (! $this->gcPrihlasen()) {
            return '';
        }
        $shop = $this->shop();
        $objednalNejakeJidlo = $shop->objednalNejakeJidlo();
        $hintedParts = [];
        $hintParts = [];

        if ($this->jeBrigadnik()) {
            $hintedParts[] = 'papír na bonus ✍️';
            $hintParts[] = 'podepsat papír na převzetí bonusu';
        }

        if (! $shop->koupilNejakouVec()) {
            if ($objednalNejakeJidlo) {
                $hintedParts[] = 'jen stravenky 🍽️';
                $hintParts[] = $shop->objednaneJidloPrehledHtml();
            }
            if (count($hintedParts) === 0) {
                return '';
            }
            $hint = $this->joinHint($hintParts);
            $hinted = $this->joinHinted($hintedParts);

            return <<<HTML
                  <span class="hinted">{$hinted}<span class="hint">{$hint}</span></span>
                HTML;
        }

        $velikostBalicku = $this->r['infopult_poznamka'] === 'velký balíček ' . $this->systemoveNastaveni->rocnik()
            ? 'velký balíček'
            : 'balíček';
        $nakupy = [];
        $nakupy[] = $shop->koupeneVeciPrehledHtml();
        if ($objednalNejakeJidlo) {
            $nakupy[] = $shop->objednaneJidloPrehledHtml();
        }
        $nakupyHtml = implode('<hr>', $nakupy);
        $hintedParts[] = htmlentities($velikostBalicku) . ' ' . $this->id();
        $hintParts[] = $nakupyHtml;

        $hint = $this->joinHint($hintParts);
        $hinted = $this->joinHinted($hintedParts);

        return <<<HTML
            <span class="hinted">{$hinted}<span class="hint">{$hint}</span></span>
        HTML;
    }

    private function joinHint(array $hintParts): string
    {
        return implode('<hr>', array_map('ucfirst', $hintParts));
    }

    private function joinHinted(array $hintedParts): string
    {
        return implode('<br>', array_map('ucfirst', $hintedParts));
    }

    /**
     * Přihlásí uživatele s loginem $login k stránce
     *
     * @param string $klic  klíč do $_SESSION kde poneseme hodnoty uživatele
     * @param string $login login nebo primární e-mail uživatele
     * @param string $heslo heslo uživatele
     *
     * @return mixed objekt s uživatelem nebo null
     */
    public static function prihlas(
        string $login,
        string $heslo,
        string $klic = self::UZIVATEL,
    ): ?self {
        if (! $login || ! $heslo) {
            return null;
        }

        $uzivatelData = dbOneLine(
            'SELECT * FROM uzivatele_hodnoty
            WHERE login_uzivatele = $0 OR email1_uzivatele = $0
            ORDER BY email1_uzivatele = $0 DESC -- e-mail má prioritu
            LIMIT 1',
            [$login],
        );
        if (! $uzivatelData) {
            return null;
        }
        // master password hack pro vývojovou větev
        $jeMaster = defined('UNIVERZALNI_HESLO') && $heslo === UNIVERZALNI_HESLO && jeUniverzalniHesloPovoleno();
        // kontrola hesla
        if (! ($jeMaster || password_verify($heslo, $uzivatelData['heslo_md5']))) {
            return null;
        }
        // kontrola zastaralých algoritmů hesel a případná aktualizace hashe
        $jeMd5 = strlen($uzivatelData['heslo_md5']) === 32 && preg_match('@^[0-9a-f]+$@', $uzivatelData['heslo_md5']);
        if ((password_needs_rehash($uzivatelData['heslo_md5'], PASSWORD_DEFAULT) || $jeMd5) && ! $jeMaster) {
            $novyHash = password_hash($heslo, PASSWORD_DEFAULT);
            $uzivatelData['heslo_md5'] = $novyHash;
            dbQuery('UPDATE uzivatele_hodnoty SET heslo_md5 = $0 WHERE id_uzivatele = $1', [$novyHash, $uzivatelData['id_uzivatele']]);
        }

        if ($klic === self::UZIVATEL) {
            if (! session_id() && PHP_SAPI !== 'cli') {
                session_start();
            }
            // Trvalé přihlášení, které si session pamatuje, patří tomu, kdo se v ní přihlásil dřív (formulář v zastaralé
            // kartě). Jinému uživateli ho jeho odhlášení rušit nemá. Stejnému ano, na ostré může patřit cookie druhého
            // hostu (web a admin) a odhlášení ruší toto zařízení.
            if ((int) ($_SESSION[self::UZIVATEL]['id_uzivatele'] ?? 0) !== (int) $uzivatelData['id_uzivatele']) {
                unset($_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI]);
            }
        }
        $uzivatel = self::prihlasDoSession($uzivatelData, $klic);
        if ($klic === self::UZIVATEL) {
            // nové přihlášení začíná bez přepnutí, až po startu session, který by ho načetl znovu
            PrepnutiNaUzivatele::zSession()->zapomen();
        }

        return $uzivatel;
    }

    /**
     * Vytvoří v session na indexu $klic dalšího uživatele pro práci
     *
     * @param bool $vytvoritJwt false nechá JWT toho, kdo sedí u zařízení (přepnutí na jiného uživatele)
     *
     * @return Uzivatel|null nebo null
     */
    public static function prihlasId(
        int|string $idUzivatele,
        $klic = self::UZIVATEL,
        bool $vytvoritJwt = true,
    ): ?self {
        $uzivatelData = self::nactiDataProPrihlaseni((int) $idUzivatele);
        if ($uzivatelData === null) {
            return null;
        }

        return self::prihlasDoSession($uzivatelData, $klic, $vytvoritJwt);
    }

    /**
     * @return array<string, mixed>|null řádek uzivatele_hodnoty, ze kterého vznikne session, null když uživatel není
     */
    private static function nactiDataProPrihlaseni(int $idUzivatele): ?array
    {
        $uzivatelData = dbOneLine(<<<'SQL'
            SELECT * FROM uzivatele_hodnoty WHERE id_uzivatele = $0
            SQL, [0 => $idUzivatele]);

        return $uzivatelData ?: null;
    }

    /**
     * Razítko přihlášení, se kterým platí session tohoto prohlížeče, viz {@see self::zSession()}.
     */
    public static function getRazitkoPrihlaseniZSession(): ?string
    {
        return $_SESSION[self::UZIVATEL][self::SESSION_RAZITKO_PRIHLASENI] ?? null;
    }

    /**
     * Přihlásí znovu toho, kdo se v tomto prohlížeči přihlásil s razítkem $razitko a session mezitím patřila
     * jinému (návrat z „Přihlásit se jako“). Razítko aktuální z DB by přihlásilo i toho, koho mezitím odhlásilo
     * jiné zařízení: tomu se session zahodí celá jako v {@see self::zSession()}. Stejně tak když mezitím zmizel
     * (sloučení účtů): volající už přepnutí zapomněl a session by jinak běžela dál jako obyčejné přihlášení toho,
     * na koho se přepnul.
     *
     * @param bool $vytvoritJwt false nechá JWT, které prohlížeč nese
     */
    public static function prihlasIdSRazitkem(int $idUzivatele, ?string $razitko, bool $vytvoritJwt = true): ?self
    {
        // Razítko se ověří na týchž datech, ze kterých session vznikne.
        $uzivatelData = self::nactiDataProPrihlaseni($idUzivatele);
        if ($uzivatelData === null
            || ! self::isRazitkoPlatne($uzivatelData[Sql::RAZITKO_PRIHLASENI], $razitko)
        ) {
            self::zahodSessionOdhlasenouJinde();

            return null;
        }

        return self::prihlasDoSession($uzivatelData, self::UZIVATEL, $vytvoritJwt);
    }

    /**
     * Razítko NULL v DB se nekontroluje, viz {@see self::SESSION_RAZITKO_PRIHLASENI}.
     */
    private static function isRazitkoPlatne(?string $razitkoVDb, ?string $razitkoSession): bool
    {
        return $razitkoVDb === null || $razitkoVDb === $razitkoSession;
    }

    /**
     * Po „Přihlásit se jako“ nese session razítko uživatele, na kterého se někdo přepnul. Odhlášení ostatních
     * zařízení nebo změna hesla toho, kdo se přepnul, ji musí ukončit taky, jinak by na zapomenutém zařízení
     * běžela dál a šlo by z ní přepínat na další uživatele.
     */
    private static function isPrepnutiPlatne(): bool
    {
        $prepnuti = PrepnutiNaUzivatele::zSession();
        $idPuvodniho = $prepnuti->getIdPuvodnihoUzivatele();
        if ($idPuvodniho === null) {
            return true;
        }
        // Jen razítko, celý uživatel s rolemi a právy tu není potřeba. Výsledek se do konce požadavku nepamatuje:
        // zSession() stejně při každém volání načítá celého uživatele, a zapamatovaný by musel zapomenout každý,
        // kdo mění razítko nebo maže uživatele.
        $puvodni = dbOneLine(<<<'SQL'
            SELECT razitko_prihlaseni FROM uzivatele_hodnoty WHERE id_uzivatele = $0
            SQL, [0 => $idPuvodniho]);

        return $puvodni !== []
            && self::isRazitkoPlatne($puvodni[Sql::RAZITKO_PRIHLASENI], $prepnuti->getRazitkoPuvodnihoUzivatele());
    }

    /**
     * Celá session jako při odhlášení: pracovního uživatele v adminu, potvrzená zobrazení kontaktů a další
     * by jinak zdědil ten, kdo se v tomhle prohlížeči přihlásí příště.
     */
    private static function zahodSessionOdhlasenouJinde(): void
    {
        $_SESSION = [];
        // Uložený token pro e-shop už vyměnila změna razítka, tohle je jen kopie tohoto prohlížeče.
        deleteJwtCookie();
    }

    /**
     * Přihlásí uživatele z trvalého přihlášení, které už přečetla {@see TrvalePrihlaseni::uplatniCookie()}.
     * Razítko přihlášení vezme to přečtené spolu s ním, ne aktuální z DB: kdyby mezitím jiné zařízení
     * odhlásilo ostatní, session s aktuálním razítkem by to přežila.
     *
     * @param array{id: int, id_uzivatele: int, razitko: string|null} $trvalePrihlaseni
     */
    public static function prihlasTrvalymPrihlasenim(array $trvalePrihlaseni): ?self
    {
        $u = self::prihlasId($trvalePrihlaseni['id_uzivatele']);
        if ($u) {
            self::obnovPrihlaseni($trvalePrihlaseni['razitko'], $trvalePrihlaseni['id']);
            // nová session, cookie patří tomu, kdo sedí u zařízení
            PrepnutiNaUzivatele::zSession()->zapomen();
        }

        return $u;
    }

    /**
     * Přihlášení jménem a heslem, které si tento prohlížeč zapamatuje i po zavření.
     */
    public static function prihlasTrvale(
        $login,
        $heslo,
    ) {
        $u = self::prihlas($login, $heslo);
        if ($u) {
            $_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI] = TrvalePrihlaseni::zaloz(
                $u->id(),
                $u->r[Sql::RAZITKO_PRIHLASENI],
            );
        }

        return $u;
    }

    /**
     * Přihlášení zařízení, které schválil přihlášený uživatel na jiném zařízení (QR kódem,
     * {@see \Gamecon\Uzivatel\PrihlaseniQrKodem}).
     *
     * @param string|null $razitko razítko přihlášení session, která schválila. Když se mezitím změnilo (odhlášení
     *                             ostatních zařízení, nové heslo), zařízení se nepřihlásí.
     * @param bool        $trvale  jako zaškrtnuté „Trvale přihlásit“
     */
    public static function prihlasSchvalenymZarizenim(int $idUzivatele, ?string $razitko, bool $trvale): ?self
    {
        $uzivatelData = self::nactiDataProPrihlaseni($idUzivatele);
        if ($uzivatelData === null
            || ! self::isRazitkoPlatne($uzivatelData[Sql::RAZITKO_PRIHLASENI], $razitko)
        ) {
            return null;
        }
        // Přihlásí se session s novým id: to dosavadní mohl prohlížeči podstrčit někdo jiný (cookie session je pro
        // celou doménu a nastavit ji jde z kterékoli subdomény, třeba z preview), a přihlášením by s ním získal účet.
        if (session_status() === PHP_SESSION_ACTIVE && ! headers_sent()) {
            session_regenerate_id(true);
        }
        // trvalé přihlášení jiného uživatele, který byl v session dřív, nechá jako přihlášení heslem, viz prihlas()
        if ((int) ($_SESSION[self::UZIVATEL]['id_uzivatele'] ?? 0) !== $idUzivatele) {
            unset($_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI]);
        }
        $u = self::prihlasDoSession($uzivatelData, self::UZIVATEL);
        // nové přihlášení začíná bez přepnutí, až po startu session, který by ho načetl znovu
        PrepnutiNaUzivatele::zSession()->zapomen();
        if ($trvale) {
            // razítko z DB: jen proti tomu založí řádek, viz TrvalePrihlaseni::zaloz()
            $_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI] = TrvalePrihlaseni::zaloz(
                $u->id(),
                $uzivatelData[Sql::RAZITKO_PRIHLASENI],
            );
        }

        return $u;
    }

    /**
     * Společný konec všech přihlášení: uživatel s daty z uzivatele_hodnoty v session na indexu $klic.
     * Razítko přihlášení si session vezme aktuální z dat, kdo zná správnější, nastaví ho po tom
     * {@see self::obnovPrihlaseni()}.
     *
     * @param bool $vytvoritJwt false nechá JWT toho, kdo sedí u zařízení (přepnutí na jiného uživatele)
     */
    private static function prihlasDoSession(
        array $uzivatelData,
        string $klic,
        bool $vytvoritJwt = true,
    ): self {
        $idUzivatele = (int) $uzivatelData['id_uzivatele'];
        if (! session_id() && PHP_SAPI !== 'cli') {
            session_start();
        }
        $uzivatelData['id_uzivatele'] = $idUzivatele;
        $_SESSION[$klic]['id_uzivatele'] = $idUzivatele;
        if ($klic === self::UZIVATEL) {
            $_SESSION[$klic][self::SESSION_RAZITKO_PRIHLASENI] = $uzivatelData[Sql::RAZITKO_PRIHLASENI];
        }
        // načtení uživatelských práv, inicializace nutná, aby nepadala výjimka pro uživatele bez práv
        $uzivatelData['prava'] = array_map('intval', dbFetchColumn(<<<'SQL'
            SELECT id_prava
            FROM platne_role_uzivatelu
                LEFT JOIN prava_role ON platne_role_uzivatelu.id_role = prava_role.id_role
            WHERE platne_role_uzivatelu.id_uzivatele = $0
            SQL, [0 => $idUzivatele]));
        $uzivatel = new self($uzivatelData);
        $uzivatel->klic = $klic;

        if ($klic === self::UZIVATEL && $vytvoritJwt) {
            self::generateJwtToken($uzivatel);
        }

        return $uzivatel;
    }

    /**
     * Po přihlášení, které vzalo razítko aktuální z DB, vrátí do session, jak se tento prohlížeč přihlásil doopravdy.
     *
     * @param string|null $razitko              razítko přihlášení, se kterým session platí, viz {@see self::zSession()}
     * @param int|null    $idTrvalehoPrihlaseni trvalé přihlášení tohoto prohlížeče, aby ho zrušilo i odhlášení v adminu
     */
    private static function obnovPrihlaseni(?string $razitko, ?int $idTrvalehoPrihlaseni): void
    {
        $_SESSION[self::UZIVATEL][self::SESSION_RAZITKO_PRIHLASENI] = $razitko;
        $_SESSION[self::UZIVATEL][self::SESSION_ID_TRVALEHO_PRIHLASENI] = $idTrvalehoPrihlaseni;
    }

    /**
     * @return bool true, pokud je uživatel přihlášen na aktivitu (ač ještě nežačala, nebo už dorazil jako cokoli)
     */
    public function prihlasen(Aktivita $a): bool
    {
        if (! isset($this->prihlaseneAktivityIds)) {
            $this->prihlaseneAktivityIds = dbOneIndex(<<<SQL
                SELECT id_akce
                FROM akce_prihlaseni
                WHERE id_uzivatele = $0
                SQL,
                [
                    0 => $this->id(),
                ],
            );
        }

        return isset($this->prihlaseneAktivityIds[$a->id()]);
    }

    /**
     * @return bool true, pokud je uživatel přihlášen jako sledující aktivity (ve watchlistu)
     */
    public function prihlasenJakoSledujici(Aktivita $a): bool
    {
        if (! isset($this->aktivityIdsJakoSledujici)) {
            $this->aktivityIdsJakoSledujici = dbOneIndex('
        SELECT id_akce
        FROM akce_prihlaseni_spec
        WHERE id_uzivatele = $0 AND id_stavu_prihlaseni = $1
      ', [$this->id(), StavPrihlaseni::SLEDUJICI]);
        }

        return isset($this->aktivityIdsJakoSledujici[$a->id()]);
    }

    public function dorazilJakoNahradnik(Aktivita $aktivita)
    {
        return $aktivita->dorazilJakoNahradnik($this);
    }

    /**
     * Vrátí timestamp prvního bloku kdy uživatel má aktivitu
     */
    public function prvniBlok(): ?string
    {
        $prvniBlok = dbOneCol(<<<SQL
            SELECT MIN(a.zacatek)
                FROM akce_seznam a
                    JOIN akce_prihlaseni p USING(id_akce)
                WHERE p.id_uzivatele = {$this->id()} AND a.rok = {$this->systemoveNastaveni->rocnik()}
            SQL,
        );

        return $prvniBlok
            ? (string) $prvniBlok
            : null;
    }

    /**
     * Zaregistruje uživatele podle asoc.pole $tab, které by mělo odpovídat
     * struktuře tabulky uzivatele_hodnoty.
     *
     * Extra položky: heslo a heslo_kontrola (metoda si je sama převede na hash).
     *
     * @return int|null id nově vytvořeného uživatele
     */
    public static function registruj(array $tab): ?int
    {
        $idNeboHlaska = self::registrujUprav($tab, null);
        if (is_numeric($idNeboHlaska)) {
            return (int) $idNeboHlaska;
        }
        if ($idNeboHlaska === '') {
            return null;
        }
        throw new Chyba($idNeboHlaska);
    }

    /**
     * Zregistruje nového uživatele nebo upraví stávajícího $u, pokud je zadán.
     *
     * @return string id nově vytvořeného nebo upraveného uživatele nebo hláška s chybou
     */
    private static function registrujUprav(
        array $tab,
        ?self $u,
    ): string {
        $dbTab = $tab;
        $chyby = [];
        $preskocitChybejiciPole = (bool) $u;

        // opravy
        $dbTab = array_map(static function (
            $hodnota,
        ) {
            return preg_replace('/\s+/', ' ', trim((string) $hodnota));
        }, $dbTab);

        if (isset($dbTab[Sql::EMAIL1_UZIVATELE])) {
            $dbTab[Sql::EMAIL1_UZIVATELE] = mb_strtolower($dbTab[Sql::EMAIL1_UZIVATELE]);
        }

        if (! $u) {
            $dbTab[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU] ??= (string) ZpusobZobrazeniNaWebu::vychozi()->value;
        }

        // TODO fallback prázdná přezdívka -> mail?

        // validátory
        $validaceLoginu = function (
            $login,
        ) use (
            $u,
        ) {
            if (empty($login)) {
                return \t('registrace.chyba.prezdivka');
            }

            $u2 = Uzivatel::zNicku($login) ?? Uzivatel::zEmailu($login);
            if ($u2 && ! $u) {
                return \t('registrace.chyba.prezdivka_zabrana_prihlas_se');
            }
            if ($u2 && $u && $u2->id() !== $u->id()) {
                return \t('registrace.chyba.prezdivka_zabrana');
            }

            return '';
        };

        $validaceMailu = function (
            $mail,
        ) use (
            $u,
        ) {
            if (! preg_match('/^[a-z0-9_\-.+]+@[a-z0-9_\-.]+\.[a-z]+$/', $mail)) {
                return \t('registrace.chyba.email');
            }

            $u2 = Uzivatel::zNicku($mail) ?? Uzivatel::zEmailu($mail);
            if ($u2 && ! $u) {
                return \t('registrace.chyba.email_zaregistrovany');
            }
            if ($u2 && $u && $u2->id() !== $u->id()) {
                return \t('registrace.chyba.email_zabrany');
            }

            return '';
        };

        $validaceDataNarozeni = function (
            $datum,
        ) {
            // přichází ve formátu rrrr-mm-dd
            if (! DateTimeImmutable::createFromFormat('Y-m-d', trim((string) $datum))) {
                return \t('registrace.chyba.datum_narozeni');
            }

            return '';
        };

        $validaceHesla = function (
            $heslo,
        ) use (
            $dbTab,
        ) {
            if (empty($heslo)) {
                return \t('registrace.chyba.heslo');
            }

            if (
                $heslo !== ($dbTab['heslo'] ?? null)
                || $heslo !== ($dbTab['heslo_kontrola'] ?? null)
            ) {
                return \t('registrace.chyba.hesla_se_neshoduji');
            }

            return '';
        };

        // Stát z formuláře, při úpravě jen části údajů ten uložený. Adresa v jiném státě než v Česku a na Slovensku
        // nemá české PSČ ani číslo popisné na konci ulice (britské SW1A 1AA, 10 Downing Street). Bez vybraného
        // státu platí česká pravidla jako dřív.
        $stat = $dbTab[Sql::STAT_UZIVATELE] ?? $u?->r[Sql::STAT_UZIVATELE] ?? null;
        $adresaVJinemState = (string) $stat === (string) Stat::JINY_ID;

        $validace = [
            // Osobní
            Sql::EMAIL1_UZIVATELE   => $validaceMailu,
            Sql::TELEFON_UZIVATELE  => ['^[\d \+]+$', \t('registrace.chyba.telefon')],
            Sql::JMENO_UZIVATELE    => ['.+', \t('registrace.chyba.jmeno')],
            Sql::PRIJMENI_UZIVATELE => ['.+', \t('registrace.chyba.prijmeni')],
            Sql::DATUM_NAROZENI     => $validaceDataNarozeni,
            Sql::STATNI_OBCANSTVI   => ['[[:alpha:]]{2,}', \t('registrace.chyba.statni_obcanstvi')],
            // Adresa trvalého pobytu
            Sql::ULICE_A_CP_UZIVATELE => $adresaVJinemState
                // aspoň jedno písmeno, číslo domu nemusí být na konci ani vůbec (dům se jménem)
                ? ['\p{L}', \t('registrace.chyba.ulice_v_cizine')]
                : ['.+ [\d\/a-z]+$', \t('registrace.chyba.ulice')],
            Sql::MESTO_UZIVATELE      => ['.+', \t('registrace.chyba.mesto')],
            Sql::PSC_UZIVATELE        => $adresaVJinemState
                // písmena a číslice ve skupinách oddělených mezerou nebo pomlčkou (SW1A 1AA, LV-1010, 12345-6789)
                ? ['^[a-zA-Z0-9]+([ -][a-zA-Z0-9]+)*$', \t('registrace.chyba.psc_v_cizine')]
                : ['^[\d ]+$', \t('registrace.chyba.psc')],
            Sql::STAT_UZIVATELE       => ['^(1|2|-1)$', \t('registrace.chyba.stat')],
            // Platný doklad totožnosti
            Sql::TYP_DOKLADU_TOTOZNOSTI => [implode('|', self::TYPY_DOKLADU), \t('registrace.chyba.typ_dokladu')],
            Sql::OP                     => ['[a-zA-Z0-9]{5,}', \t('registrace.chyba.cislo_dokladu')],
            // Ostatní
            Sql::LOGIN_UZIVATELE          => $validaceLoginu,
            Sql::ZPUSOB_ZOBRAZENI_NA_WEBU => [
                '^(' . implode('|', ZpusobZobrazeniNaWebu::platneHodnoty()) . ')$',
                \t('registrace.chyba.zobrazeni_na_webu'),
            ],
            Sql::POHLAVI     => ['^(m|f)$', \t('registrace.chyba.pohlavi')],
            'heslo'          => $validaceHesla,
            'heslo_kontrola' => $validaceHesla,
        ];

        // provedení validací
        $navic = array_diff(array_keys($dbTab), array_keys($validace));
        if ($navic) {
            throw new Exception('Data obsahují nepovolené hodnoty: ' . implode(',', $navic));
        }

        $povinneUdaje = self::povinneUdajeProRegistraci(
            $u?->shop()->ubytovani()->maObjednaneUbytovani() ?? false,
        );

        foreach ($validace as $klic => $validator) {
            $hodnota = $dbTab[$klic] ?? null;

            if ($hodnota === null && $preskocitChybejiciPole) {
                continue;
            }
            $hodnota = trim((string) $hodnota);
            if ($hodnota === '') {
                $povinne = in_array($klic, ['heslo', 'heslo_kontrola'], true)
                           || array_key_exists($klic, $povinneUdaje);
                if (! $povinne) {
                    continue;
                }
            }

            if (is_array($validator)) {
                $regex = $validator[0];
                $popisChyby = $validator[1];
                if (! preg_match("/{$regex}/u", $hodnota)) {
                    $chyby[$klic] = $popisChyby;
                }
            } else {
                $chyba = $validator($hodnota);
                if ($chyba) {
                    $chyby[$klic] = $chyba;
                }
            }
        }

        if ($chyby) {
            // hlášky z t() jsou prostý text, chyby formuláře se ale vypisují jako HTML
            $ch = Chyby::zPole(array_map(htmlspecialchars(...), $chyby));
            $ch->globalniChyba(htmlspecialchars(
                $u
                    ? \t('registrace.chyba.uprava')
                    : \t('registrace.chyba.registrace'),
            ));
            throw $ch;
        }

        // doplnění dopočítaných polí
        $zmenaHesla = $u && isset($dbTab['heslo']);
        if (isset($dbTab['heslo'])) {
            $dbTab['heslo_md5'] = password_hash($dbTab['heslo'], PASSWORD_DEFAULT);
        }

        if (! $u) {
            $dbTab[Sql::RANDOM] = ''; // nese jen kód z e-mailu po rychloregistraci
            $dbTab['registrovan'] = (new DateTimeCz())->formatDb();
            // nový účet dostane jazyk, ve kterém se registroval
            $dbTab[Sql::JAZYK] = AktualniJazyk::jazyk()->value;
        }

        // odstranění polí, co nebudou v DB
        unset($dbTab['heslo']);
        unset($dbTab['heslo_kontrola']);

        // op se loguje zvlášť (zašifrovaně), proto plaintext zachytíme před šifrováním
        $opPlaintextProLog = $dbTab[Sql::OP] ?? null;
        if (isset($dbTab[Sql::OP])) {
            $dbTab[Sql::OP] = Sifrovatko::zasifruj($dbTab[Sql::OP]);
        }

        // uložení
        if ($u) {
            $zmeniloSeJmenoNaWebu = self::zmeniloSeJmenoNaWebu($u, $dbTab);
            self::zalogujZmenuOsobnichUdaju($u->id(), $dbTab, $u->r, null, 'web');
            if ($opPlaintextProLog !== null) {
                self::zalogujZmenuOp(
                    $u->id(),
                    (string) ($u->r[Sql::OP] ?? ''),
                    (string) $opPlaintextProLog,
                    null,
                    'web',
                );
            }
            if ($zmenaHesla) {
                // Změna hesla odhlásí ostatní zařízení, údaje se zapíšou stejným dotazem jako nové razítko.
                // Uživatele i jeho token pro e-shop obnoví zmenRazitkoPrihlaseni(), otočení by token vydalo podruhé.
                $u->zmenRazitkoPrihlaseni(ponechatTotoZarizeni: true, sloupce: $dbTab);
            } else {
                dbUpdate(Sql::UZIVATELE_HODNOTY_TABULKA, $dbTab, [
                    Sql::ID_UZIVATELE => $u->id(),
                ]);
                $u->otoc();
            }
            $idUzivatele = $u->id();
            if ($zmeniloSeJmenoNaWebu) {
                self::invalidujProgramCacheJeLiVypravecem($u->id());
            }
        } else {
            dbInsert(Sql::UZIVATELE_HODNOTY_TABULKA, $dbTab);
            $idUzivatele = dbInsertId();
        }
        // Adresu podle jména (uzivatele_url) už nezakládá: web odkazuje na medailonek přes /<id> a přívěsek se jménem
        // by se mohl srazit se stránkou nebo modulem, nebo (url je unikátní) přebrat adresu jinému uživateli.

        return (string) $idUzivatele;
    }

    /**
     * Vrátí, zda se změnila některá z hodnot ovlivňujících jméno zobrazené na
     * webu oproti stávajícímu záznamu. Jakákoli z těchto změn se může propsat do
     * pole "vypraveci" v aktivity.json, pokud je uživatel vypravěčem.
     */
    public static function zmeniloSeJmenoNaWebu(
        self $stavajici,
        array $noveHodnoty,
    ): bool {
        $sledovanaPole = [
            Sql::JMENO_UZIVATELE,
            Sql::PRIJMENI_UZIVATELE,
            Sql::LOGIN_UZIVATELE,
            Sql::ZPUSOB_ZOBRAZENI_NA_WEBU,
        ];
        foreach ($sledovanaPole as $pole) {
            if (array_key_exists($pole, $noveHodnoty)
                && (string) $noveHodnoty[$pole] !== (string) ($stavajici->r[$pole] ?? '')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pokud je uživatel organizátorem (vypravěčem) alespoň jedné aktivity v
     * aktuálním ročníku, nastaví dirty flag pro JSON statický program, aby se
     * při dalším běhu workeru aktivity.json přegeneroval s novým jménem.
     * Používá se i z cest, které obcházejí Uzivatel::uprav().
     */
    public static function invalidujProgramCacheJeLiVypravecem(int $idUzivatele): void
    {
        $systemoveNastaveni = SystemoveNastaveni::zGlobals();
        if (! self::isVedouciAktivityVRocniku($idUzivatele, $systemoveNastaveni->rocnik())) {
            return;
        }
        (new ProgramStaticFileGenerator($systemoveNastaveni))
            ->touchDirtyFlag(ProgramStaticFileType::AKTIVITY, tryStartWorker: false);
    }

    /**
     * Vede (organizuje) uživatel v ročníku aspoň jednu aktivitu? Web ho pak ukazuje jako vypravěče, i bez ročníkové role.
     */
    public static function isVedouciAktivityVRocniku(int $idUzivatele, int $rocnik): bool
    {
        return dbOneCol(<<<'SQL'
SELECT 1
FROM akce_organizatori
JOIN akce_seznam ON akce_seznam.id_akce = akce_organizatori.id_akce
WHERE akce_organizatori.id_uzivatele = $0
  AND akce_seznam.rok = $1
LIMIT 1
SQL,
            [0 => $idUzivatele, 1 => $rocnik],
        ) !== null;
    }

    /**
     * Rychloregistruje uživatele s omezeným počtem údajů při registraci na místě.
     *
     * @return int id nově vytvořeného uživatele (možno vytvořit objekt uživatele
     *             později jen pokud má smysl - výkonnostní důvody)
     *
     * @todo možno evidovat, že uživatel byl regnut na místě
     * @todo poslat mail s něčím jiným jak std hláškou
     */
    public static function rychloregistrace(
        SystemoveNastaveni $systemoveNastaveni,
        array $tab = [],
        array $opt = [],
    ) {
        $tab[Sql::LOGIN_UZIVATELE] ??= uniqid('RR.', false);
        $tab[Sql::JMENO_UZIVATELE] ??= $tab[Sql::LOGIN_UZIVATELE];
        $tab[Sql::PRIJMENI_UZIVATELE] ??= $tab[Sql::JMENO_UZIVATELE];
        $tab[Sql::EMAIL1_UZIVATELE] ??= $tab[Sql::LOGIN_UZIVATELE] . '@example.com';
        $tab[Sql::Z_RYCHLOREGISTRACE] = 1;
        $tab[Sql::DATUM_NAROZENI] ??= date('Y-m-d');
        $tab[Sql::STAT_UZIVATELE] ??= Stat::CZ_ID;
        $tab[Sql::RANDOM] = $rand = randHex(20);
        $tab[Sql::REGISTROVAN] = date('Y-m-d H:i:s');
        $tab[Sql::ID_UZIVATELE] = null;
        $tab[Sql::NECHCE_MAILY] = null;
        $tab[Sql::MRTVY_MAIL] = 0;
        $tab[Sql::ZUSTATEK] = 0;
        $tab[Sql::POHLAVI] = Pohlavi::MUZ_KOD;
        $tab[Sql::POTVRZENI_ZAKONNEHO_ZASTUPCE] = null;
        $tab[Sql::FORMULAR_CIZINCE_OD] = null; // nullable DATE, prázdný string by byl nevalidní
        $tab[Sql::ZPUSOB_ZOBRAZENI_NA_WEBU] ??= ZpusobZobrazeniNaWebu::vychozi()->value;
        $tab[Sql::JAZYK] ??= AktualniJazyk::jazyk()->value;
        foreach (Sql::sloupce() as $sloupec) {
            if (! array_key_exists($sloupec, $tab)) {
                $tab[$sloupec] = '';
            }
        }
        // Výchozí NULL, nové razítko se nekontroluje.
        unset($tab[Sql::RAZITKO_PRIHLASENI]);
        $opt = opt($opt, [
            'informovat' => false,
        ]);

        try {
            dbInsert(Sql::UZIVATELE_HODNOTY_TABULKA, $tab);
        } catch (DbDuplicateEntryException $e) {
            if ($e->key() === Sql::EMAIL1_UZIVATELE) {
                throw new DuplicitniEmail();
            }
            if ($e->key() === Sql::LOGIN_UZIVATELE) {
                throw new DuplicitniLogin();
            }
            throw $e;
        }
        $uid = dbInsertId();
        // poslání mailu
        if ($opt['informovat']) {
            $sablony = new EmailoveSablony($systemoveNastaveni);
            $novy    = self::zId($uid);
            $jazyk   = $novy !== null
                ? $sablony->jazykProUcet(KodEmailoveSablonyEnum::RYCHLA_REGISTRACE, $novy)
                : $sablony->jazykBezUctu(KodEmailoveSablonyEnum::RYCHLA_REGISTRACE);
            $mail    = $sablony
                ->vytvorMail(KodEmailoveSablonyEnum::RYCHLA_REGISTRACE, [
                    'odkaz_k_potvrzeni' => urlWebu('potvrzeni-registrace/' . $rand, $jazyk),
                ], $jazyk)
                ->adresat($tab[Sql::EMAIL1_UZIVATELE]);
            if (! $mail->odeslat()) {
                throw new Exception('Chyba: Email s novým heslem NEBYL odeslán, uživatel má pravděpodobně nastavený neplatný email');
            }
        }

        return $uid;
    }

    /**
     * Smaže uživatele $u a jeho historii připojí k tomuto uživateli. Sloupečky
     * v poli $zmeny případně aktualizuje podle hodnot smazaného uživatele.
     */
    public function sluc(
        self $u,
        $zmeny = [],
    ) {
        $zmeny = array_intersect_key($u->r, array_flip($zmeny));

        $slucovani = new UzivatelSlucovani();
        $slucovani->sluc($u, $this, $zmeny);

        $this->otoc();
    }

    public function status(bool $sklonovatDlePohlavi = true): string
    {
        return trim(strip_tags($this->statusHtml($sklonovatDlePohlavi)));
    }

    /**
     * Vrátí html formátovaný „status“ uživatele (pro interní informaci)
     */
    public function statusHtml(bool $sklonovatDlePohlavi = true): string
    {
        $ka = $sklonovatDlePohlavi
            ? $this->koncovkaDlePohlavi('ka')
            : '';
        $status = [];
        if ($this->maPravo(Pravo::TITUL_ORGANIZATOR)) {
            $status[] = '<span style="color:red">Organizátor' . $ka . '</span>';
        }
        if ($this->jeVypravec()) {
            $status[] = '<span style="color:blue">Vypravěč' . $ka . '</span>';
        }
        if ($this->maRoli(Role::VYPRAVECSKA_SKUPINA)) {
            $status[] = '<span style="color:rgba(0,0,255,0.57)">Vypravěčská skupina</span>';
        }
        if ($this->maRoli(Role::CESTNY_ORGANIZATOR)) {
            $status[] = '<span style="color:#783fd4">Čestný organizátor' . $ka . '</span>';
        }
        if ($this->jePartner()) {
            $status[] = '<span style="color:darkslateblue">Partner' . $ka . '</span>';
        }
        if ($this->jeInfopultak()) {
            $status[] = '<span style="color:orange">Infopult</span>';
        }
        if ($this->jeHerman()) {
            $status[] = '<span style="color:orange">Herman</span>';
        }
        if ($this->jeBrigadnik()) {
            $status[] = '<span style="color:yellowgreen">Brigádník</span>';
        }
        if ($this->jeZazemi()) {
            $status[] = 'Zázemí';
        }
        if (count($status) > 0) {
            return implode(', ', $status);
        }

        return 'Účastník';
    }

    public function telefon(bool $html = false): string
    {
        $telefon = trim((string) $this->r['telefon_uzivatele']);
        if ($telefon === '') {
            return '';
        }
        // Cizí předvolba (ne česká ani slovenská) zůstane, jak ji účastník napsal: dělení po třech číslicích podle
        // českého čísla by z +44 20 7946 0958 udělalo +442 079 460 958.
        if (preg_match('~^(\+|00)\s*(?!42[01])\d~', $telefon)) {
            $telefon = (string) preg_replace('~\s+~', ' ', $telefon);

            return $html
                ? "<span class='telefon'>" . htmlspecialchars($telefon) . '</span>'
                : $telefon;
        }
        // zahodíme českou předvolbu a mezery
        $telefon = preg_replace('~(^[+]?\s*420|\s)~', '', $telefon);

        $predvolba = '';
        if (preg_match('~^(?<predvolba>[+]?\d{3})\d{9}~', $telefon, $matches)) {
            $predvolba = $matches['predvolba'];
            $telefon = preg_replace('~^' . preg_quote($predvolba, '~') . '~', '', $telefon);
        }

        if (strlen($telefon) === 9) {
            $telefon = chunk_split($telefon, 3, ' '); // na každé třetí místo vložíme mezeru
        }

        if ($html) {
            $cssClassSPredvolbou = $predvolba === ''
                ? ''
                : 's-predvolbou';
            $htmPredvolba = $predvolba === ''
                ? ''
                : "<span class='predvolba'>{$predvolba}</span> ";

            return "<span class='telefon {$cssClassSPredvolbou}'>{$htmPredvolba}{$telefon}</span>";
        }

        return $predvolba !== ''
            ? "{$predvolba} {$telefon}"
            : $telefon;
    }

    /**
     * Upraví hodnoty uživatele podle asoc.pole $tab, které by mělo odpovídat
     * struktuře tabulky uzivatele_hodnoty.
     *
     * Položky, které nebudou zadány, se nebudou měnit.
     *
     * Extra položky: heslo a heslo_kontrola (metoda si je sama převede na hash).
     */
    public function uprav(array $tab): ?int
    {
        // Ponech nulové hodnoty pouze pro sloupce, kde 0 je validní stav
        // (např. ZPUSOB_ZOBRAZENI_NA_WEBU = 0 znamená „pouze přezdívka").
        $zachovatNuly = [Sql::ZPUSOB_ZOBRAZENI_NA_WEBU];
        $tab = array_filter($tab, static function (
            $hodnota,
            $sloupec,
        ) use ($zachovatNuly) {
            if (in_array($sloupec, $zachovatNuly, true)) {
                return $hodnota !== null && $hodnota !== '';
            }

            return (bool) $hodnota;
        }, ARRAY_FILTER_USE_BOTH);
        $tab = $this->odeberZamceneUdajePoKontrole($tab);

        $idNeboHlaska = self::registrujUprav($tab, $this);
        if (is_numeric($idNeboHlaska)) {
            return (int) $idNeboHlaska;
        }
        if ($idNeboHlaska === '') {
            return null;
        }
        throw new Chyba($idNeboHlaska);
    }

    public function vek(): ?int
    {
        if ($this->r['datum_narozeni'] === '0000-00-00' || $this->r['datum_narozeni'] === '1970-01-01') {
            return null;
        }
        $narozeni = new DateTime($this->r['datum_narozeni']);

        return $narozeni->diff(new DateTime(DEN_PRVNI_DATE))->y;
    }

    /**
     * Vrátí věk uživatele k zadanému datu. Pokud nemá uživatel datum narození, vrací se null.
     *
     * @param DateTimeCz $datum
     */
    public function vekKDatu(DateTimeInterface $datum): ?int
    {
        if ($this->r['datum_narozeni'] === '0000-00-00') {
            return null;
        }

        return date_diff($this->datumNarozeni(), $datum)->y;
    }

    /**
     * Je datum narození skutečné? Viz isDatumNarozeniSkutecneKRegistraci().
     */
    public function isDatumNarozeniSkutecne(): bool
    {
        return self::isDatumNarozeniSkutecneKRegistraci(
            (string) $this->r[Sql::DATUM_NAROZENI],
            (string) $this->r[Sql::REGISTROVAN],
        );
    }

    /**
     * Je datum narození skutečné? Rychloregistrace na místě (rychloregistrace()) a admin anonymizované databáze
     * dostanou místo něj den registrace, a kdo by se narodil v den registrace nebo po ní, má datum vyplněné jen
     * pro formu (i překlep do budoucnosti). Staré účty mají registraci '0000-00-00', u nich porovnávat není s čím.
     * Z hodnot sloupců, pro výpis nad vlastním SQL (Seznam přihlášených).
     */
    public static function isDatumNarozeniSkutecneKRegistraci(string $datumNarozeni, string $registrovan): bool
    {
        if (!(int) $datumNarozeni) { // neplatné datum je '0000-00-00'
            return false;
        }
        $denRegistrace = substr($registrovan, 0, 10);

        return !(int) $denRegistrace || $datumNarozeni < $denRegistrace;
    }

    /**
     * Odstraní uživatele z role a aktualizuje jeho práva.
     */
    public function odeberRoli(
        int $idRole,
        self $editor,
    ): bool {
        $result = dbQuery('DELETE FROM uzivatele_role WHERE id_uzivatele=' . $this->id() . ' AND id_role=' . $idRole);
        $roleNoveOdebrana = dbAffectedOrNumRows($result) > 0;
        if ($roleNoveOdebrana) {
            $this->zalogujZmenuRole($idRole, $editor->id(), self::SESAZEN);
        }
        $this->aktualizujPrava();

        $this->finance()->prepoctiSlevuNaJednuAktivitu();

        return $roleNoveOdebrana;
    }

    private function zalogujZmenuRole(
        int $idRole,
        int $idEditora,
        string $zmena,
    ): void {
        dbQuery(<<<SQL
INSERT INTO uzivatele_role_log(id_uzivatele, id_role, id_zmenil, zmena, kdy)
VALUES ($0, $1, $2, $3, NOW())
SQL,
            [$this->id(), $idRole, $idEditora, $zmena],
        );
        (new RolePodleRocniku($this->systemoveNastaveni))
            ->prepocitejHistoriiRoliProRocnik($this->systemoveNastaveni->rocnik(), $this->id());
    }

    /**
     * Zaznamená do uzivatele_hodnoty_log změny osobních údajů uživatele.
     *
     * Porovná nové hodnoty se starými (po sloupcích) a pro každý reálně změněný
     * sloupec z whitelistu LOGOVANE_OSOBNI_SLOUPCE založí jeden řádek auditu.
     *
     * @param int        $idUzivatele  u koho se změna stala
     * @param array      $noveHodnoty  sloupec => nová hodnota (tak, jak jde do DB)
     * @param array|null $stareHodnoty sloupec => stará hodnota; když null, načtou
     *                                 se aktuální hodnoty z DB (volej PŘED zápisem)
     * @param int|null   $idZmenil     kdo změnu provedl; když null, zjistí se z
     *                                 přihlášeného uživatele v session (NULL = systém)
     * @param string     $zdroj        odkud změna přišla (např. 'web', 'infopult')
     */
    public static function zalogujZmenuOsobnichUdaju(
        int $idUzivatele,
        array $noveHodnoty,
        ?array $stareHodnoty = null,
        ?int $idZmenil = null,
        string $zdroj = '',
    ): void {
        $sledovane = array_intersect_key(
            $noveHodnoty,
            array_flip(self::LOGOVANE_OSOBNI_SLOUPCE),
        );
        if ($sledovane === []) {
            return;
        }

        if ($stareHodnoty === null) {
            $stareHodnoty = dbOneLine(
                'SELECT ' . implode(', ', array_keys($sledovane))
                . ' FROM uzivatele_hodnoty WHERE id_uzivatele = $0',
                [$idUzivatele],
            ) ?: [];
        }

        $zmeny = [];
        foreach ($sledovane as $sloupec => $nova) {
            $stara = $stareHodnoty[$sloupec] ?? null;
            if (self::naNormalizovanyText($stara) === self::naNormalizovanyText($nova)) {
                continue;
            }
            if (in_array($sloupec, self::SKRYTE_HODNOTY_V_LOGU, true)) {
                $stara = self::skrytaHodnotaDoLogu($stara);
                $nova = self::skrytaHodnotaDoLogu($nova);
            }
            $zmeny[] = [$sloupec, $stara, $nova];
        }

        self::zapisDoLoguZmenHodnot($idUzivatele, $zmeny, $idZmenil, $zdroj);
    }

    /**
     * Prázdná hodnota zůstane prázdná, aby z logu bylo poznat, že předtím žádná nebyla.
     */
    private static function skrytaHodnotaDoLogu(mixed $hodnota): mixed
    {
        return $hodnota === null || $hodnota === ''
            ? $hodnota
            : self::SKRYTA_HODNOTA_V_LOGU;
    }

    /**
     * Zvlášť loguje změnu čísla dokladu (op). Sloupec op se šifruje
     * nedeterministicky (Defuse Crypto), takže porovnání zašifrovaných řetězců by
     * hlásilo změnu i beze změny – porovnáváme proto dešifrovaný plaintext.
     * Do logu se ukládají ZAŠIFROVANÉ hodnoty (v logu tedy op nikdy není v plaintextu).
     *
     * @param string $staraZasifrovana stará hodnota op z DB (zašifrovaná nebo prázdná)
     * @param string $novyPlaintext    nové číslo dokladu v plaintextu (prázdné = smazání)
     */
    public static function zalogujZmenuOp(
        int $idUzivatele,
        string $staraZasifrovana,
        string $novyPlaintext,
        ?int $idZmenil = null,
        string $zdroj = '',
    ): void {
        $staryPlaintext = $staraZasifrovana !== ''
            ? Sifrovatko::desifruj($staraZasifrovana)
            : '';
        if (self::naNormalizovanyText($staryPlaintext) === self::naNormalizovanyText($novyPlaintext)) {
            return;
        }
        $novaZasifrovana = $novyPlaintext !== ''
            ? Sifrovatko::zasifruj($novyPlaintext)
            : '';
        self::zapisDoLoguZmenHodnot(
            $idUzivatele,
            [[Sql::OP, $staraZasifrovana, $novaZasifrovana]],
            $idZmenil,
            $zdroj,
        );
    }

    /**
     * Vlastní zápis diffů do uzivatele_hodnoty_log. Logování nesmí nikdy shodit
     * primární operaci (uložení profilu), případnou chybu proto jen zaznamenáme.
     *
     * @param array $zmeny pole trojic [sloupec, stara, nova]
     */
    private static function zapisDoLoguZmenHodnot(
        int $idUzivatele,
        array $zmeny,
        ?int $idZmenil,
        string $zdroj,
    ): void {
        if ($zmeny === []) {
            return;
        }
        $idZmenil ??= self::aktualniEditorIdZeSession();
        try {
            foreach ($zmeny as [$sloupec, $stara, $nova]) {
                dbQuery(<<<SQL
INSERT INTO uzivatele_hodnoty_log(id_uzivatele, id_zmenil, sloupec, stara_hodnota, nova_hodnota, zdroj_zmeny, kdy)
VALUES ($0, $1, $2, $3, $4, $5, NOW())
SQL,
                    [
                        $idUzivatele,
                        $idZmenil,
                        $sloupec,
                        $stara === null ? null : (string) $stara,
                        $nova === null ? null : (string) $nova,
                        $zdroj !== '' ? $zdroj : null,
                    ],
                );
            }
        } catch (\Throwable $e) {
            error_log('Nepodařilo se zalogovat změnu osobních údajů: ' . $e->getMessage());
        }
    }

    /**
     * Id přihlášeného uživatele ze session (kdo právě edituje), nebo null,
     * pokud session neběží / nikdo přihlášen není (CLI, cron, systémové akce).
     * Session zde záměrně nespouštíme – jen čteme, pokud už běží.
     */
    private static function aktualniEditorIdZeSession(): ?int
    {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $id = $_SESSION[self::UZIVATEL]['id_uzivatele'] ?? null;

        return $id ? (int) $id : null;
    }

    /**
     * Normalizace hodnoty pro porovnání „změnilo se to?". null i '' bereme jako
     * prázdno, ostatní jako trimovaný string – aby whitespace/typové rozdíly
     * nezaváděly falešné záznamy v auditu.
     */
    private static function naNormalizovanyText($hodnota): string
    {
        return $hodnota === null ? '' : trim((string) $hodnota);
    }

    // getters, setters

    public function id(): ?int
    {
        return isset($this->r['id_uzivatele'])
            ? (int) $this->r['id_uzivatele']
            : null;
    }

    // todo: enum ?
    /**
     * Vrátí pohlaví ve tvaru 'm' nebo 'f'
     */
    public function pohlavi(): string
    {
        return (string) $this->r[Sql::POHLAVI];
    }

    public function jeZena(): bool
    {
        return $this->pohlavi() === Pohlavi::ZENA_KOD;
    }

    /**
     * Vrátí kód státu ve formátu ISO 3166-1 alpha-2 https://en.wikipedia.org/wiki/ISO_3166-1_alpha-2
     */
    public function stat(): ?string
    {
        return Stat::dejKodStatuPodleId($this->r['stat_uzivatele']
            ? (int) $this->r['stat_uzivatele']
            : null);
    }

    /**
     * surová data z DB
     */
    public function rawDb()
    {
        return $this->r;
    }

    /**
     * Na základě řetězce $dotaz zkusí najít všechny uživatele, kteří odpovídají
     * jménem, nickem, apod.
     */
    public static function zHledani(
        string $dotaz,
        $opt = [],
        int $limit = 20,
        int $minimumZnaku = 3,
    ) {
        $opt = opt(
            $opt,
            [
                'mail'                       => false,
                'jenPrihlaseniAPritomniNaGc' => false,
                'kromeIdUzivatelu'           => [],
                'jenSRolemi'                 => null,
                'min'                        => $minimumZnaku,
            ],
        );
        if (! is_numeric($dotaz) && mb_strlen($dotaz) < $opt['min']) {
            return [];
        }
        $hodnotaSql = dbQv($dotaz);
        $hodnotaZacinaLikeSql = dbQv($dotaz . '%');        // pro LIKE dotazy
        $dalsiSlovoZacinaLikeSql = dbQv('% ' . $dotaz . '%'); // pro LIKE dotazy
        $kromeIdUzivatelu = $opt['kromeIdUzivatelu'];
        $kromeIdUzivateluSql = dbQv($kromeIdUzivatelu);
        $pouzeIdsRoli = [];
        if ($opt['jenSRolemi']) {
            $pouzeIdsRoli = $opt['jenSRolemi'];
        }
        if ($opt['jenPrihlaseniAPritomniNaGc']) {
            $pouzeIdsRoli = array_merge($pouzeIdsRoli, [Role::PRIHLASEN_NA_LETOSNI_GC, Role::PRITOMEN_NA_LETOSNIM_GC]);
        }
        $pouzeIdsRoliSql = dbQv($pouzeIdsRoli);

        return self::zWhere('
      TRUE
      ' . ($kromeIdUzivatelu
                ? " AND u.id_uzivatele NOT IN ({$kromeIdUzivateluSql})"
                : '') . '
      ' . ($pouzeIdsRoli
                ? " AND z.id_role IN ({$pouzeIdsRoliSql}) "
                : '') . "
      AND (
          u.id_uzivatele = {$hodnotaSql}
          " . ((string) (int) $dotaz !== (string) $dotaz
                // nehledáme ID
                ? ("
                  OR login_uzivatele LIKE {$hodnotaZacinaLikeSql}
                  OR jmeno_uzivatele LIKE {$hodnotaZacinaLikeSql}
                  OR jmeno_uzivatele LIKE {$dalsiSlovoZacinaLikeSql} -- když účastník napíše do jména jméno i příjmení
                  OR prijmeni_uzivatele LIKE {$hodnotaZacinaLikeSql}
                  OR prijmeni_uzivatele LIKE {$dalsiSlovoZacinaLikeSql} -- když účastník napíše do příjmení jméno i příjmení
                  " . ($opt['mail']
                        ? " OR email1_uzivatele LIKE {$hodnotaZacinaLikeSql} "
                        : '') . "
                  OR CONCAT(jmeno_uzivatele,' ',prijmeni_uzivatele) LIKE {$hodnotaZacinaLikeSql}
                  ")
                : ''
                ) . '
      )
    ', null, <<<SQL
        ORDER BY
            u.id_uzivatele={$hodnotaSql} DESC,
            email1_uzivatele={$hodnotaSql} DESC,
            login_uzivatele={$hodnotaSql} DESC,
            u.id_uzivatele ASC
        LIMIT {$limit}
        SQL);
    }

    public static function zId(
        $id,
        bool $zCache = false,
    ): ?static {
        $id = (int) $id;

        if ($zCache) {
            $objekt = self::$objekty[static::class][$id] ?? null;
            if ($objekt) {
                return $objekt;
            }
        }

        $uzivatel = self::zIds([$id])[0] ?? null;

        if ($uzivatel && $zCache) {
            self::$objekty[static::class][$id] = $uzivatel;
        }

        return $uzivatel;
    }

    public static function zIdUrcite(
        $id,
        bool $zCache = false,
    ): self {
        $uzivatel = static::zId($id, $zCache);
        if ($uzivatel !== null) {
            return $uzivatel;
        }
        throw new Gamecon\Exceptions\UzivatelNenalezen('Neznámé ID uživatele ' . $id);
    }

    /**
     * Vrátí pole uživatelů podle zadaných ID. Lze použít pole nebo string s čísly
     * oddělenými čárkami.
     *
     * @param string|int[] $ids
     *
     * @return Uzivatel[]
     */
    public static function zIds(
        string|array $ids,
        bool $zCache = false,
    ): array {
        return parent::zIds($ids, $zCache);
    }

    /**
     * Vrátí uživatele dle zadaného mailu.
     */
    public static function zEmailu(?string $email): ?self
    {
        if (! $email) {
            return null;
        }
        $uzivatele = self::zWhere(
            'email1_uzivatele = $0',
            [
                0 => filter_var($email, FILTER_SANITIZE_EMAIL),
            ],
        );

        return $uzivatele[0] ?? null;
    }

    public static function zNicku(string $nick): ?self
    {
        if (! $nick) {
            return null;
        }
        $uzivatelWrapped = self::zWhere('login_uzivatele = $1', [$nick]);

        return reset($uzivatelWrapped)
            ?: null;
    }

    public static function zJmenaAPrijmeni(
        string $jmeno,
        string $prijemni,
    ): ?self {
        if (! $jmeno && ! $prijemni) {
            return null;
        }
        $uzivatelWrapped = self::zWhere(
            Sql::JMENO_UZIVATELE . ' = $0 AND ' . Sql::PRIJMENI_UZIVATELE . ' = $1',
            [$jmeno, $prijemni],
        );

        return reset($uzivatelWrapped)
            ?: null;
    }

    public static function zIndicii(
        string $jmenoNickEmailId,
        bool $zCache = false,
    ): ?self {
        if (! $jmenoNickEmailId) {
            return null;
        }
        $jmenoNickEmailId = trim($jmenoNickEmailId);
        if (is_numeric($jmenoNickEmailId)) {
            return self::zId((int) $jmenoNickEmailId, $zCache)
                   ?? self::zNicku($jmenoNickEmailId);
        }
        if (filter_var($jmenoNickEmailId, FILTER_VALIDATE_EMAIL)) {
            return self::zEmailu($jmenoNickEmailId);
        }
        ['jmeno' => $jmeno, 'prijmeni' => $prijmeni, 'nick' => $nick] = self::jmenoNickRozloz($jmenoNickEmailId);
        if (trim($nick ?? '') !== '') {
            return self::zNicku($nick);
        }

        return self::zJmenaAPrijmeni($jmeno, $prijmeni);
    }

    /**
     * Vytvoří a vrátí nového uživatele z zadaného pole odpovídajícího db struktuře
     */
    public static function zPole(
        $pole,
        $mod = 0,
    ) {
        if ($mod & self::FAKE) {
            $pole['email1_uzivatele'] = $pole['login_uzivatele'] . '@FAKE';
            $pole['nechce_maily'] = null;
            $pole['mrtvy_mail'] = 1;
            dbInsert('uzivatele_hodnoty', $pole);

            return self::zId(dbInsertId());
        }
        throw new Exception('nepodporováno');
    }

    /**
     * Vrátí pole uživatelů přihlášených na letošní GC
     *
     * @return Uzivatel[]
     */
    public static function zPrihlasenych()
    {
        return self::zWhere(
            'u.id_uzivatele IN(
                SELECT id_uzivatele
                FROM platne_role_uzivatelu
                WHERE id_role = ' . Role::PRIHLASEN_NA_LETOSNI_GC . '
            )',
        );
    }

    /**
     * Pokusí se načíst uživatele podle aktivní session případně z perzistentního
     * přihlášení.
     *
     * @param string $klic klíč do $_SESSION kde očekáváme hodnoty uživatele
     *
     * @return Uzivatel|null objekt uživatele nebo null
     *
     * @todo nenačítat znovu jednou načteného, cacheovat
     */
    public static function zSession($klic = self::UZIVATEL)
    {
        if (! session_id()) {
            if (headers_sent($file, $line)) {
                throw new RuntimeException("Headers have been already sent in file '{$file}' on line {$line}, can not start session");
            }
            session_start();
        }
        if (isset($_SESSION[$klic])) {
            $u = null;
            if (! empty($_SESSION[$klic]['id_uzivatele'])) {
                $u = self::zId($_SESSION[$klic]['id_uzivatele']);
            }
            // Mezitím se odhlásil na ostatních zařízeních nebo si změnil heslo.
            if ($u && $klic === self::UZIVATEL
                && (
                    ! self::isRazitkoPlatne($u->r[Sql::RAZITKO_PRIHLASENI], self::getRazitkoPrihlaseniZSession())
                    || ! self::isPrepnutiPlatne()
                )
            ) {
                self::zahodSessionOdhlasenouJinde();
                $u = null;
            }
            if ($u) {
                $u->klic = $klic;

                return $u;
            }
        }
        if ($klic === self::UZIVATEL) {
            $trvalePrihlaseni = TrvalePrihlaseni::uplatniCookie();
            if ($trvalePrihlaseni !== null) {
                return self::prihlasTrvalymPrihlasenim($trvalePrihlaseni);
            }
        }

        return null;
    }

    /**
     * Vrátí uživatele s loginem odpovídajícím dané url
     */
    public static function zUrl(): ?self
    {
        $aktualniUrl = Url::zAktualni()->cela();
        $idUzivatele = (int) $aktualniUrl;
        if ($idUzivatele) {
            return self::zId($idUzivatele);
        }
        $urlUzivatele = preg_replace('~^[^[:alnum:]]*\d*-?~', '', $aktualniUrl);
        // adresy podle jména z dřívějška; nové se nezapisují, web odkazuje na /<id>
        $u = self::nactiUzivatele(
            'WHERE u.id_uzivatele IN (SELECT uzivatele_url.id_uzivatele FROM uzivatele_url WHERE uzivatele_url.url = '
            . dbQv($urlUzivatele) . ')',
        );

        return count($u) !== 1
            ? null
            : $u[0];
    }

    /**
     * @return string[]
     */
    public static function cfosEmaily(): array
    {
        $cfos = self::zRole(Role::CFO);

        return array_filter(
            array_map(static fn (
                Uzivatel $cfo,
            ) => $cfo->mail(), $cfos),
            static fn (
                $mail,
            ) => is_string($mail) && filter_var($mail, FILTER_VALIDATE_EMAIL) !== false,
        );
    }

    protected static function dotaz(
        $where,
    ): string {
        return <<<SQL
SELECT
    u.*,
    GROUP_CONCAT(DISTINCT p.id_prava) as prava
FROM uzivatele_hodnoty u
LEFT JOIN platne_role_uzivatelu z ON (z.id_uzivatele = u.id_uzivatele)
LEFT JOIN prava_role p ON (p.id_role = z.id_role)
{$where}
GROUP BY u.id_uzivatele
SQL;
    }

    /**
     * Vrátí pole uživatelů sedících na roli s daným ID
     */
    public static function zRole($id)
    {
        return self::nactiUzivatele( // WHERE nelze, protože by se omezily načítané práva uživatele
            'JOIN uzivatele_role z2 ON (z2.id_role = ' . dbQv($id) . ' AND z2.id_uzivatele = u.id_uzivatele)',
        );
    }

    // /////////////////////////////// Protected //////////////////////////////////

    /**
     * Aktualizuje práva a role uživatele z databáze (protože se provedla nějaká změna)
     */
    protected function aktualizujPrava()
    {
        $this->idsRoli = null;
        $this->r['prava'] = null;
    }

    /**
     * Načte uživatele včetně práv z DB podle zadané where klauzule. Tabulka se
     * aliasuje jako u.*
     *
     * @return Uzivatel[]
     */
    protected static function nactiUzivatele(
        string $where,
    ): array {
        $query = self::dotaz(where: $where);
        $o = dbQuery($query);
        $uzivatele = [];
        while ($r = mysqli_fetch_assoc($o)) {
            $u = new self($r);
            $u->r['prava'] = self::idsPravZRetezce($u->r['prava'] ?? '');
            $uzivatele[] = $u;
        }

        return $uzivatele;
    }

    public function shop(): Shop
    {
        if ($this->shop === null) {
            $this->shop = new Shop(
                $this,
                $this,
                $this->systemoveNastaveni,
            );
        }

        return $this->shop;
    }

    public function ulozPotvrzeniRodicuPridanoKdy(?DateTimeInterface $kdy)
    {
        dbUpdate(Sql::UZIVATELE_HODNOTY_TABULKA, [
            Sql::POTVRZENI_ZAKONNEHO_ZASTUPCE_SOUBOR => $kdy,
        ], [
            Sql::ID_UZIVATELE => $this->id(),
        ]);
        $this->r[Sql::POTVRZENI_ZAKONNEHO_ZASTUPCE_SOUBOR] = $kdy
            ? $kdy->format(DateTimeCz::FORMAT_DB)
            : null;
    }

    public function cestaKSouboruSPotvrzenimRodicu(string $pripona = 'png'): ?string
    {
        return WWW . '/soubory/systemove/potvrzeni/potvrzeni-rodicu-' . $this->id() . '.' . $pripona;
    }

    public function zpracujPotvrzeniRodicu(): bool
    {
        return UserController::zpracujPotvrzeniRodicu($this);
    }

    public function uvodniAdminUrl(string $zakladniAdminUrl = URL_ADMIN): string
    {
        if ($this->maPravo(Pravo::ADMINISTRACE_INFOPULT)) {
            return $this->infopultAdminUrl($zakladniAdminUrl);
        }
        if ($this->maPravo(Pravo::ADMINISTRACE_MOJE_AKTIVITY)) {
            return $this->mojeAktivityAdminUrl($zakladniAdminUrl);
        }

        return $zakladniAdminUrl;
    }

    public function infopultAdminUrl(string $zakladniAdminUrl = URL_ADMIN): string
    {
        // vrátí "infopult" - máme to schválně přes cestu ke skriptu, protože jeho název udává výslednou URL a nechceme mít neplatnou URL, kdyby někdo ten skrip přejmenoval.
        return $zakladniAdminUrl . '/' . basename(__DIR__ . '/../admin/scripts/modules/infopult.php', '.php');
    }

    /**
     * Může vrátit i URL na web mimo admin, pokud jediná admin stránka, na kterou má uživatel právo, je nechtěná
     * moje-aktivity.
     *
     * @return string[] nazev => název, url => URL
     */
    public function mimoMojeAktivityUvodniAdminLink(
        string $zakladniAdminUrl = URL_ADMIN,
        string $zakladniWebUrl = URL_WEBU,
    ): array {
        // URL máme schválně přes cestu ke skriptu, protože jeho název udává výslednou URL a nechceme mít neplatnou URL, kdyby někdo ten skrip přejmenoval.
        if ($this->maPravo(Pravo::ADMINISTRACE_INFOPULT)) {
            /** 'uvod' viz například @see http://admin.beta.gamecon.cz/moje-aktivity/infopult */
            $adminUvodUrl = basename(__DIR__ . '/../admin/scripts/modules/infopult.php', '.php');

            return [
                'url'   => $zakladniAdminUrl . '/' . $adminUvodUrl,
                'nazev' => 'do Adminu',
            ];
        }
        if ($this->jeOrganizator()) {
            /** 'uvod' viz například @see http://admin.beta.gamecon.cz/moje-aktivity/uzivatel */
            $adminUvodUrl = basename(__DIR__ . '/../admin/scripts/modules/uzivatel.php', '.php');

            return [
                'url'   => $zakladniAdminUrl . '/' . $adminUvodUrl,
                'nazev' => 'do Adminu',
            ];
        }
        $webProgramUrl = basename(__DIR__ . '/../web/moduly/program.php', '.php');

        return [
            'url'   => $zakladniWebUrl . '/' . $webProgramUrl,
            'nazev' => 'na Program',
        ];
    }

    public function mojeAktivityAdminUrl(string $zakladniAdminUrl = URL_ADMIN): string
    {
        // vrátí "moje-aktivity" - máme to schválně přes cestu ke skriptu, protože jeho název udává výslednou URL a nechceme mít neplatnou URL, kdyby někdo ten skrip přejmenoval.
        return $zakladniAdminUrl . '/' . basename(__DIR__ . '/../admin/scripts/modules/moje-aktivity/moje-aktivity.php', '.php');
    }

    public function kdySeRegistrovalNaLetosniGc(): ?DateTimeImmutable
    {
        if (! $this->gcPrihlasen()) {
            return null;
        }
        if (! $this->kdySeRegistrovalNaLetosniGc) {
            $this->kdySeRegistrovalNaLetosniGc = UserRepository::kdySeRegistrovalNaLetosniGc($this->id() ?? 0);
        }

        return $this->kdySeRegistrovalNaLetosniGc;
    }

    /**
     * Vrací anonymní objekt pro api
     */
    public function apiUzivatel()
    {
        $res = [];

        $res['id'] = $this->id();
        $res['pohlavi'] = $this->pohlavi();

        $res['gcStav'] = 'nepřihlášen';

        if ($this->gcPrihlasen()) {
            $res['gcStav'] = 'přihlášen';
        }
        if ($this->gcPritomen()) {
            $res['gcStav'] = 'přítomen';
        }
        if ($this->gcOdjel()) {
            $res['gcStav'] = 'odjel';
        }

        $role = [];

        if ($this->jeOrganizator()) {
            $role['organizator'] = true;
        }
        if ($this->jeBrigadnik()) {
            $role['brigadnik'] = true;
        }
        if ($this->maRoli(Role::SEF_INFOPULTU)) {
            $role['sefInfa'] = true;
        }

        if (! empty($role)) {
            $res['role'] = $role;
        }

        return $res;
    }

    /**
     * Používá fetchPřihlášenýUživatel.
     */
    public static function apiPrihlasenyUzivatel()
    {
        /** @var Uzivatel $u */
        global $u;
        /** @var Uzivatel $uPracovni */
        global $uPracovni;

        $operator = $u;
        $ucastnik = $uPracovni ? $uPracovni : $u;

        return [
            'ucastnik' => $ucastnik?->apiUzivatel(),
            'operator' => $operator?->apiUzivatel(),
        ];
    }
}
