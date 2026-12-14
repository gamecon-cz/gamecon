<?php

namespace Gamecon\Uzivatel;

use Endroid\QrCode\Writer\Result\ResultInterface;
use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Aktivita\TypAktivity;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Cas\DatumVJazyce;
use Gamecon\Exceptions\NeznamyTypPredmetu;
use Gamecon\Finance\QrPlatba;
use Gamecon\Finance\SqlStruktura\SlevySqlStruktura;
use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Objekt\ObnoveniVychozichHodnotTrait;
use Gamecon\Pravo;
use Gamecon\Shop\NazevPredmetuProBfgr;
use Gamecon\Shop\Predmet;
use Gamecon\Shop\SqlStruktura\PredmetSqlStruktura as PredmetSql;
use Gamecon\Shop\TypPredmetu;
use Gamecon\Stat;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Uzivatel\Dto\PolozkaProBfgr;
use Gamecon\Uzivatel\Dto\PriceAfterDiscountDto;
use Gamecon\Uzivatel\SqlStruktura\PlatbySqlStruktura;
use NumberFormatter;
use Uzivatel;

/**
 * Třída zodpovídající za spočítání finanční bilance uživatele na GC.
 */
class Finance
{
    use ObnoveniVychozichHodnotTrait;

    public const KLIC_ZRUS_NAKUP_POLOZKY = 'zrus-nakup-polozky';

    /** Diskriminátor řádku v `slevy` pro poukaz „jedna aktivita zdarma“ (sloupec poznamka). */
    private const POZNAMKA_POUKAZ_JEDNA_AKTIVITA = 'Poukaz na jednu aktivitu zdarma';

    private const MAX_SLEVA_AKTIVIT_PROCENT = 100;
    private const PLNA_SLEVA_PROCENT        = 100;
    private const CASTECNA_SLEVA_PROCENT    = 40;

    /**
     * Kurzová rezerva pro platby v eurech. Dluh je veden v korunách, ale banka
     * příchozí euro platbu převede zpět na koruny svým (jiným a kolísajícím)
     * kurzem a se spreadem, takže by připsaná částka mohla dluh nedorovnat.
     * Eurovou částku proto navýšíme o 1,5 % (pokryje kolísání kurzu a spread,
     * úměrně velikosti platby) a přičteme pevných 0,25 € (pokryje zaokrouhlení
     * a fixní poplatky i u malých částek). Případný drobný přeplatek vracíme.
     */
    private const KURZOVA_REZERVA_EUR_NASOBEK = 1.015;
    private const KURZOVA_REZERVA_EUR_FIXNI   = 0.25;

    private ?float $stav                  = null;  // celkový výsledný stav uživatele na účtu
    private ?float $soucinitelCenyAktivit = null;              // součinitel ceny aktivit
    private ?Cenik $cenik                 = null;             // instance ceníku
    // tabulky s přehledy
    private ?array $prehled                        = null;   // tabulka s detaily o platbách
    private ?array $strukturovanyPrehled           = null;
    private ?array $polozkyProBfgr                 = null;
    private ?array $slevyNaAktivity                = null;    // pole s textovými popisy slev uživatele na aktivity
    private ?float $proplacenyBonusZaVedeniAktivit = null; // "sleva" za aktivity; nebo-li bonus vypravěče; nebo-li odměna za vedení hry; převedená na peníze
    private ?float $brigadnickaOdmena              = null;  // výplata zaměstnance (který nechce bonus/kredit na útratu; ale tvrdou měnu za tvrdou práci)
    // součásti výsledné ceny
    private ?float                $cenaAktivit                   = null;  // cena aktivit
    private ?float                $sumaStorna                    = null;  // suma storna za aktivity (je součástí ceny za aktivity)
    private ?float                $cenaUbytovani                 = null;  // cena objednaného ubytování
    private ?float                $cenaPredmetu                  = null;  // cena předmětů objednaných z shopu
    private ?float                $cenaStravy                    = null;  // cena jídel objednaných z shopu
    private ?float                $cenaVstupne                   = null;
    private ?float                $cenaVstupnePozde              = null;
    private ?float                $bonusZaAktivity          = null;  // sleva za tech. aktivity a odvedené aktivity
    private ?float                $slevaObecna                   = null;  // sleva získaná z tabulky slev
    private ?float                $nevyuzityBonusZaVedeniAktivit = null;  // zbývající sleva za odvedené aktivity (nevyužitá část)
    private ?float                $vyuzityBonusZaVedeniAktivit   = null;  // sleva za odvedené aktivity (využitá část)
    private                       $sumyPlatebVRocich             = [];  // platby připsané na účet v jednotlivých letech (zatím jen letos; protože máme obskurnost jménem "Uzavření ročníku")
    private string | false | null $datumPosledniPlatby           = null;        // datum poslední připsané platby

    private ?KategorieNeplatice $kategorieNeplatice       = null;
    private ?array              $dobrovolneVstupnePrehled = null;

    private bool $prepocitavam = false;
    /** @var array<string> */
    private array $zapocteno = [];

    private const PORADI_NADPISU = 1;
    private const PORADI_POLOZKY = 2;
    // idčka typů, podle kterých se řadí výstupní tabulka $prehled
    public const AKTIVITY        = -1;
    public const PREDMETY_STRAVA = 1;
    public const UBYTOVANI       = 2;
    // mezera na typy předmětů (1-4? viz db)
    /** čísla konstant určují pořadí zobrazení v Infopultu */
    public const VSTUPNE                    = 10;
    public const PRIPSANE_SLEVY             = 11;
    public const CELKOVA                    = 12;
    public const ZUSTATEK_Z_PREDCHOZICH_LET = 13;
    public const ORGSLEVA                   = 14; // Bonus za aktivity
    public const BRIGADNICKA_ODMENA         = 15;
    public const PLATBY_NADPIS              = 16;
    public const PLATBA                     = 17;
    public const VYSLEDNY                   = 18;
    public const KATEGORIE_NEPLATICE        = 19;

    /**
     * Vrátí výchozí vygenerovanou slevu za vedení dané aktivity
     * @return int
     */
    public static function bonusZaAktivitu(
        Aktivita           $aktivita,
        SystemoveNastaveni $systemoveNastaveni,
    ): int {
        if ($aktivita->nedavaBonus()) {
            return 0;
        }
        $delkaAktivity = $aktivita->delka();
        if ($delkaAktivity == 0) {
            return 0;
        }
        foreach ($systemoveNastaveni->bonusyZaVedeniAktivity() as $delka => $sleva) {
            if ($delkaAktivity <= $delka) {
                return $sleva;
            }
        }

        return 0;
    }

    /**
     * @param array|\Uzivatel[] $organizatori
     * @return array|\Uzivatel[]
     */
    public static function nechOrganizatorySBonusemZaVedeniAktivit(array $organizatori): array
    {
        return array_filter($organizatori, static function (
            \Uzivatel $organizator,
        ) {
            return $organizator->maPravoNaPoradaniAktivit()
                   && $organizator->maPravoNaBonusZaVedeniAktivitNeboUcastNaTechnicke();
        });
    }

    public static function prumerneVstupneRoku(int $rocnik): float
    {
        $typVstupne = TypPredmetu::VSTUPNE;

        return round(
            (float)dbOneCol(<<<SQL
SELECT SUM(cena_nakupni) / COUNT(*)
FROM shop_nakupy
JOIN shop_predmety ON shop_nakupy.id_predmetu = shop_predmety.id_predmetu
WHERE shop_predmety.typ = {$typVstupne}
    AND shop_nakupy.rok = {$rocnik}
    AND shop_nakupy.cena_nakupni > 0
SQL,
            ),
            2,
        );
    }

    public static function zaokouhli($cena): float
    {
        return round((float)$cena, 2);
    }

    /**
     * Celé koruny bez desetin, jinak se dvěma desetinnými místy (250 nebo 250,60). Čárku a pevnou mezeru mezi
     * tisíci dodá ICU podle cs_CZ, anglicky (`$jazyk`) tečku a čárku mezi tisíci (1,234.50).
     *
     * Bez `$jazyk` je zápis český v každém požadavku: částka jde i do e-mailů a adminu, které jsou česky
     * i tehdy, když je spustí návštěvník anglického webu.
     *
     * @see admin/files/formatuj-castku-1.0.js
     */
    public static function formatujCastku(float $castka, ?Jazyk $jazyk = null): string
    {
        static $formattery = [];

        $castka = self::zaokouhli($castka);
        if ($castka === 0.0) {
            $castka = 0.0; // z -0.0 by ICU udělalo „-0“
        }
        $jeCele = floor($castka) === $castka;
        $locale = ($jazyk ?? Jazyk::CESTINA)->locale();

        $klic = $locale . '|' . (int) $jeCele;
        $formatter = $formattery[$klic] ?? null;
        if ($formatter === null) {
            $formatter = new NumberFormatter($locale, NumberFormatter::DECIMAL);
            $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $jeCele ? 0 : 2);
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 2);
            $formattery[$klic] = $formatter;
        }

        $zapsanaCastka = $formatter->format($castka);
        if ($zapsanaCastka === false) {
            throw new \RuntimeException(sprintf('Částku %s se nepodařilo zapsat: %s', $castka, $formatter->getErrorMessage()));
        }

        return $zapsanaCastka;
    }

    /**
     * Částka v korunách s měnou do HTML stránky v jejím jazyce: „1 234,50&thinsp;Kč“, anglicky „CZK&nbsp;1,234.50“
     * (kód měny před částkou, jak ho používají anglické texty webu).
     */
    public static function formatujCastkuVKorunachHtml(float $castka, ?Jazyk $jazyk = null): string
    {
        $jazyk ??= AktualniJazyk::jazyk();
        $zapsanaCastka = self::formatujCastku($castka, $jazyk);

        return match ($jazyk) {
            Jazyk::CESTINA    => $zapsanaCastka . '&thinsp;Kč',
            Jazyk::ANGLICTINA => 'CZK&nbsp;' . $zapsanaCastka,
        };
    }

    /**
     * Částka v eurech s měnou do HTML stránky v jejím jazyce: „41,32&thinsp;€“, anglicky „€41.32“.
     */
    public static function formatujCastkuVEurechHtml(float $castka, ?Jazyk $jazyk = null): string
    {
        $jazyk ??= AktualniJazyk::jazyk();
        $zapsanaCastka = self::formatujCastku($castka, $jazyk);

        return match ($jazyk) {
            Jazyk::CESTINA    => $zapsanaCastka . '&thinsp;€',
            Jazyk::ANGLICTINA => '€' . $zapsanaCastka,
        };
    }

    /**
     * Částka pro SQL a sloupce DECIMAL(10, 2) jako zůstatek: vždy s tečkou a dvěma desetinnými místy (-25.61, 500.00),
     * nezávisle na locale a bez zbytků z plovoucí čárky (0.1 + 0.2).
     */
    public static function formatujCastkuProSql(float $castka): string
    {
        $castka = self::zaokouhli($castka);
        if ($castka === 0.0) {
            $castka = 0.0; // bez „-0.00“
        }

        return number_format($castka, 2, '.', '');
    }

    /**
     * @param \Uzivatel $u uživatel, pro kterého se finance sestavují
     * @param float $zustatek zůstatek na účtu z minulých GC
     * @param bool $logovat ukládat seznam předmětů?
     */
    public function __construct(
        private readonly \Uzivatel          $u,
        private readonly float              $zustatekZPredchozichRocniku,
        private readonly SystemoveNastaveni $systemoveNastaveni,
        private readonly bool               $logovat = true,
    ) {
    }

    public function obnovUdaje(): void
    {
        $this->obnovVychoziHodnotyObjektu();
    }

    /** Cena za uživatelovy aktivity */
    public function cenaAktivit(): float
    {
        if ($this->cenaAktivit === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiAktivity();
            }
        }

        return $this->cenaAktivit;
    }

    public function cenaPredmetyAStrava(): float
    {
        return $this->cenaPredmetu() + $this->cenaStravy();
    }

    public function cenaPredmetu(): float
    {
        if ($this->cenaPredmetu === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->cenaPredmetu;
    }

    public function cenaStravy(): float
    {
        if ($this->cenaStravy === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->cenaStravy;
    }

    public function cenaUbytovani(): float
    {
        if ($this->cenaUbytovani === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->cenaUbytovani;
    }

    /**
     * Vrátí / nastaví datum posledního provedení platby
     *
     * @return string|null datum poslední platby
     */
    public function datumPosledniPlatby(): ?string
    {
        if ($this->datumPosledniPlatby === null) {
            $this->datumPosledniPlatby = dbOneCol(<<<SQL
                SELECT MAX(provedeno) AS datum
                FROM platby
                WHERE castka > 0 AND id_uzivatele = {$this->u->id()}
                SQL,
                                         ) ?? false;
        }

        return $this->datumPosledniPlatby !== false
            ? $this->datumPosledniPlatby
            : null;
    }

    public function prehledPopis(): string
    {
        $out = [];
        foreach ($this->serazenyPrehled() as $r) {
            $out[] = $r['nazev'] . ' ' . $r['castka'];
        }

        return implode(', ', $out);
    }

    private function prehled(): array
    {
        if ($this->prehled === null) {
            $this->prehled = [];
            if ($this->logovat) {
                $this->prepocti();
            }
        }

        return $this->prehled;
    }

    private function serazenyPrehled(): array
    {
        $prehled = $this->prehled();
        usort($prehled, [static::class, 'cmp']);

        return $prehled;
    }

    public function dejStrukturovanyPrehled(): array
    {
        if ($this->strukturovanyPrehled === null) {
            if ($this->logovat) {
                $this->prepocti();
            }
        }

        return $this->strukturovanyPrehled ?? [];
    }

    /**
     * Vrátí položky pro BFGR export
     * @return array<PolozkaProBfgr>
     */
    public function dejPolozkyProBfgr(): array
    {
        if ($this->polozkyProBfgr === null) {
            if ($this->logovat) {
                $this->prepocti();
            }
        }

        return $this->polozkyProBfgr ?? [];
    }

    /**
     * Připíše aktuálnímu uživateli platbu ve výši $castka.
     * @throws \DbDuplicateEntryException
     */
    public function pripis(
        string | float | int $castka,
        \Uzivatel            $provedl,
        ?string              $poznamka = null,
        string | int | null  $idFioPlatby = null,
        ?\DateTimeInterface  $kdy = null,
    ): void {
        $rok = $kdy?->format('Y') ?? $this->systemoveNastaveni->rocnik();
        dbInsert(
            PlatbySqlStruktura::PLATBY_TABULKA,
            [
                PlatbySqlStruktura::ID_UZIVATELE => $this->u->id(),
                PlatbySqlStruktura::FIO_ID       => $idFioPlatby
                    ?: null,
                PlatbySqlStruktura::CASTKA       => prevedNaFloat($castka),
                PlatbySqlStruktura::ROK          => $rok,
                PlatbySqlStruktura::PROVEDL      => $provedl->id(),
                PlatbySqlStruktura::POZNAMKA     => $poznamka
                    ?: null,
                PlatbySqlStruktura::PROVEDENO    => ($kdy ?? $this->systemoveNastaveni->ted())->format(DateTimeCz::FORMAT_DB),
            ],
        );
    }

    /**
     * Připíše aktuálnímu uživateli $u slevu ve výši $sleva
     */
    public function pripisSlevu(
        string | float | int $sleva,
        ?string              $poznamka,
        \Uzivatel            $provedl,
    ): float {
        $sleva = prevedNaFloat($sleva);
        dbQuery(
            'INSERT INTO slevy(id_uzivatele, castka, rok, provedl, poznamka) VALUES ($1, $2, $3, $4, $5)',
            [$this->u->id(), $sleva, ROCNIK, $provedl->id(), $poznamka
                ?: null],
        );

        return $sleva;
    }

    /** Vrátí aktuální stav na účtu uživatele pro tento rok */
    public function stav(): float
    {
        if ($this->stav === null) {
            $this->prepocti();
        }

        return $this->stav;
    }

    /** Vrátí výši obecné slevy připsané uživateli pro tento rok. */
    public function slevaObecna(): float
    {
        if ($this->slevaObecna === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiSlevy();
            }
        }

        return $this->slevaObecna;
    }

    /** Vrátí člověkem čitelný stav účtu */
    public function formatovanyStav(bool $vHtmlFormatu = true)
    {
        $mezera = $vHtmlFormatu
            ? '&thinsp;'
            // thin space
            : ' ';

        return self::formatujCastku($this->stav()) . $mezera . 'Kč';
    }

    public function slevaZaAktivityVProcentech(): float
    {
        return 100 - ($this->soucinitelCenyAktivit() * 100);
    }

    /**
     * Výše vypravěčské slevy (celková)
     */
    public function bonusZaAktivity(): float
    {
        if ($this->bonusZaAktivity === null) {
            $this->bonusZaAktivity = 0.0;
            $this->zapoctiAktivity();
            $this->zapoctiSlevy();
            $this->zapoctiVedeniAktivit();
        }

        return $this->bonusZaAktivity;
    }

    /**
     * Výše zbývající vypravěčské slevy
     */
    public function nevyuzityBonusZaAktivity(): float
    {
        if ($this->nevyuzityBonusZaVedeniAktivit === null) {
            $this->nevyuzityBonusZaVedeniAktivit = 0.0;
            $this->prepocti();
        }

        return $this->nevyuzityBonusZaVedeniAktivit;
    }

    /**
     * Výše použitého bonusu za vypravěčství (vyčerpané vypravěčské slevy)
     */
    public function vyuzityBonusZaAktivity(): float
    {
        if ($this->vyuzityBonusZaVedeniAktivit === null) {
            $this->prepocti();
        }

        return $this->vyuzityBonusZaVedeniAktivit;
    }

    /**
     * Popisy slev na aktivity v jazyce požadavku (prostý text), v adminu a reportech česky.
     *
     * @return array<string>
     */
    public function slevyNaAktivity(): array
    {
        if ($this->slevyNaAktivity === null) {
            $this->slevyNaAktivity = [];
            if ($this->u->maPravo(Pravo::AKTIVITY_ZDARMA)) {
                $this->slevyNaAktivity[] = t('finance.slevy.sleva_procent', ['procent' => (string) self::PLNA_SLEVA_PROCENT]);
            } elseif ($this->u->maPravo(Pravo::CASTECNA_SLEVA_NA_AKTIVITY)) {
                $this->slevyNaAktivity[] = t('finance.slevy.sleva_procent', ['procent' => (string) self::CASTECNA_SLEVA_PROCENT]);
            }
        }

        return $this->slevyNaAktivity;
    }

    /**
     * Tričko zdarma za dosažení bonusu je ještě navíc k tomuto. Takže totální maximální počet triček zdarma je
     * @see maximalniPocetLibovolnychTricekZdarmaBezBonusovych
     * + @see maximalniPocetBonusovychTricekZdarma
     */
    public function maximalniPocetLibovolnychTricekZdarmaBezBonusovych(): int
    {
        return $this->u->maPravo(Pravo::DVE_JAKAKOLI_TRICKA_ZDARMA)
            ? 2
            : (
            $this->u->maPravo(Pravo::JAKEKOLIV_TRICKO_ZDARMA)
                ? 1
                : 0
            );
    }

    /**
     * Za dosažení bonusu je zdarma jedno libovolné (nejlevnější) tričko v košíku.
     */
    public function maximalniPocetBonusovychTricekZdarma(): int
    {
        return $this->u->maPravo(Pravo::MODRE_TRICKO_ZDARMA) && $this->bonusZaAktivity() >= $this->systemoveNastaveni->modreTrickoZdarmaOd()
            ? 1
            : 0;
    }

    /**
     * Viz ceník
     * @param Jazyk $jazyk jazyk textů, výchozí čeština viz {@see Cenik::getTextySlev()}
     * @param list<int> $bezPrav práva, jejichž slevu nevypisovat, viz {@see Cenik::slevySpecialni()}
     * @return array<string> prostý text
     */
    public function slevyVse(Jazyk $jazyk = Jazyk::CESTINA, array $bezPrav = []): array
    {
        return $this->cenik()->slevySpecialni($jazyk, $bezPrav);
    }

    /**
     * Vrací součinitel ceny aktivit jako float číslo. Např. 0.0 pro aktivity
     * zdarma a 1.0 pro aktivity za plnou cenu.
     */
    public function soucinitelCenyAktivit(
    ): float {
        if ($this->soucinitelCenyAktivit === null) {
            // pomocné proměnné
            $sleva = 0; // v procentech
            // výpočet pravidel
            if ($this->u->maPravo(Pravo::AKTIVITY_ZDARMA)) {
                $sleva                   += self::PLNA_SLEVA_PROCENT;
                $this->slevyNaAktivity[] = t('finance.slevy.aktivity_zdarma');
            } elseif ($this->u->maPravo(Pravo::CASTECNA_SLEVA_NA_AKTIVITY)) {
                $sleva                   += self::CASTECNA_SLEVA_PROCENT;
                $this->slevyNaAktivity[] = t('finance.slevy.aktivity_se_slevou', ['procent' => (string) $sleva]);
            }
            if ($sleva > self::MAX_SLEVA_AKTIVIT_PROCENT) {
                // omezení výše slevy na maximální hodnotu
                $sleva = self::MAX_SLEVA_AKTIVIT_PROCENT;
            }
            $soucinitelCenyAktivit = (100 - $sleva) / 100;
            // výsledek
            $this->soucinitelCenyAktivit = (float)$soucinitelCenyAktivit;
        }

        return $this->soucinitelCenyAktivit;
    }

    public function cenaVstupne(): float
    {
        if ($this->cenaVstupne === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->cenaVstupne;
    }

    public function cenaVstupnePozde(): float
    {
        if ($this->cenaVstupnePozde === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->cenaVstupnePozde;
    }

    public function proplacenyBonusZaAktivity(): float
    {
        if ($this->proplacenyBonusZaVedeniAktivit === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->proplacenyBonusZaVedeniAktivit;
    }

    public function brigadnickaOdmena(): float
    {
        if ($this->brigadnickaOdmena === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiAktivity();
            }
        }

        return $this->brigadnickaOdmena;
    }

    /**
     * Započítá do mezisoučtů aktivity uživatele
     */
    private function zapoctiAktivity(): void
    {
        if (!empty($this->zapocteno[__FUNCTION__])) {
            throw new \RuntimeException(
                sprintf('Započítání %s již proběhlo.', __FUNCTION__),
            );
        }
        $this->cenaAktivit          = 0.0;
        $this->brigadnickaOdmena    = 0.0;
        $this->sumaStorna           = 0.0;
        $this->bonusZaAktivity ??= 0.0;

        $soucinitelAktivit     = $this->soucinitelCenyAktivit();
        $rok                   = ROCNIK;
        $idUcastnika           = $this->u->id();
        $technicka             = TypAktivity::TECHNICKA; // výpomoc, jejíž cena se započítá jako bonus vypravěče, který může použít na nákup na GC
        $brigadnicka           = TypAktivity::BRIGADNICKA; // placený "zaměstnanec"
        $prihlasenAleNedorazil = StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL;
        $pozdeZrusil           = StavPrihlaseni::POZDE_ZRUSIL;

        $sql = <<<SQL
SELECT
    aktivita.nazev_akce AS nazev,
    (
        aktivita.cena
        * (stav_prihlaseni.platba_procent/100)
        * IF(aktivita.bez_slevy OR aktivita.typ IN ($technicka, $brigadnicka), 1.0, $soucinitelAktivit)
        * IF(aktivita.typ IN ($technicka, $brigadnicka) AND prihlaseni.id_stavu_prihlaseni IN ($prihlasenAleNedorazil, $pozdeZrusil), 0.0, 1.0) -- zrušit 'storno' pro pozdě odhlášené technické a brigádnické aktivity
     ) AS cena,
    aktivita.typ,
    stav_prihlaseni.id_stavu_prihlaseni,
    discounts_generated.castka as sleva_prima
FROM (
    SELECT * FROM akce_prihlaseni WHERE id_uzivatele = $idUcastnika
    UNION
    SELECT * FROM akce_prihlaseni_spec WHERE id_uzivatele = $idUcastnika
) AS prihlaseni
JOIN akce_seznam AS aktivita
    ON prihlaseni.id_akce = aktivita.id_akce
JOIN akce_prihlaseni_stavy AS stav_prihlaseni
    ON prihlaseni.id_stavu_prihlaseni = stav_prihlaseni.id_stavu_prihlaseni
LEFT JOIN discounts_generated
    ON discounts_generated.id_akce = aktivita.id_akce
    AND discounts_generated.rok = aktivita.rok
    AND discounts_generated.id_uzivatele = $idUcastnika
WHERE aktivita.rok = $rok
SQL;

        $result = dbFetchAll($sql);

        foreach ($result as $r) {
            if ($r['typ'] == TypAktivity::TECHNICKA) {
                if ($this->u->maPravoNaBonusZaVedeniAktivitNeboUcastNaTechnicke()) {
                    $this->bonusZaAktivity += (float)$r['cena'];
                }
            } elseif ($r['typ'] == TypAktivity::BRIGADNICKA) {
                if ($this->u->jeBrigadnik()) {
                    $this->brigadnickaOdmena += (float)$r['cena'];
                }
            } else {
                // sleva_prima (generovaná sleva k aktivitě) snižuje účtovanou cenu;
                // storno níže ale počítáme z plné ceny — penále za neúčast se slevou nesnižujeme.
                $this->cenaAktivit += $r['cena'] - ($r['sleva_prima'] ?? 0.0);
                $idStavuPrihlaseni = (int)$r['id_stavu_prihlaseni'];
                if ($idStavuPrihlaseni === StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL) {
                    $this->sumaStorna += $r['cena'];
                } elseif ($idStavuPrihlaseni === StavPrihlaseni::POZDE_ZRUSIL) {
                    $this->sumaStorna += ($r['cena'] / 2);
                }
            }

            // název položky je HTML (přehled financí ho vypisuje, jak je), poznámka z t() je prostý text
            $poznamka = '';
            if ($r['id_stavu_prihlaseni'] == StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL) {
                $poznamka = ' <i>' . htmlspecialchars(t('finance.polozka.nedorazil', ['pohlavi' => $this->u->pohlavi()])) . '</i>';
            }
            if ($r['id_stavu_prihlaseni'] == StavPrihlaseni::POZDE_ZRUSIL) {
                $poznamka = ' <i>' . htmlspecialchars(t('finance.polozka.odhlasen_pozde', ['pohlavi' => $this->u->pohlavi()])) . '</i>';
            }
            if ($r['id_stavu_prihlaseni'] == StavPrihlaseni::SLEDUJICI) {
                continue;
            }
            $castkaAktivity = in_array($r['typ'], TypAktivity::interniTypy())
                ? 0.0
                : (float)$r['cena'];
            $castkaAktivity -= $r['sleva_prima'] ?? 0.0;
            $this->log(
                nazev: $r['nazev'] . $poznamka,
                castka: $castkaAktivity,
                kategorie: self::AKTIVITY,
                idPolozky: null,
            );
            $this->logPolozkaProBfgr(
                nazev: $r['nazev'] . $poznamka,
                pocet: 1,
                priceAfterDiscountDto: new PriceAfterDiscountDto(
                    finalPrice: $castkaAktivity,
                    discount: $r['sleva_prima'] ?? 0.0,
                ),
                typ: self::AKTIVITY,
                kodPredmetu: '',
                idPredmetu: '',
            );
        }
        $this->zapocteno[__FUNCTION__] = true;
    }

    public function sumaPlateb(
        ?int $rocnik = null,
        bool $prepocti = false,
    ): float {
        $rocnik ??= $this->systemoveNastaveni->rocnik();
        if (!isset($this->sumyPlatebVRocich[$rocnik]) || $prepocti) {
            $uzivatelSystemId = \Uzivatel::SYSTEM;
            // popis platby přijde z t() (v jazyce požadavku, v adminu česky), poznámka k platbě je data
            $result           = dbQuery(<<<SQL
                SELECT
                    NULLIF(COALESCE(pripsano_na_ucet_banky, provedeno), '0000-00-00 00:00:00') as datum,
                    IF(provedl=$uzivatelSystemId,
                      $0,
                      IFNULL(poznamka, $1)
                      ) as popis,
                    castka as cena
                FROM platby
                WHERE id_uzivatele = {$this->u->id()} AND rok = $rocnik
                SQL,
                [0 => t('finance.polozka.platba_na_ucet'), 1 => t('finance.polozka.bez_poznamky')],
            );
            $sumaPlateb       = 0.0;
            $jazyk            = AktualniJazyk::jazyk();
            while ($row = mysqli_fetch_assoc($result)) {
                $sumaPlateb += (float)$row['cena'];
                // Nulové datum ('0000-00-00') je v DB možné (sql_mode nemá NO_ZERO_DATE) a PHP
                // by ho přeložilo na uvěřitelné „30. 11.“ místo aby bylo vidět, že datum chybí.
                $datum = '';
                if ($row['datum'] !== null) {
                    $datumPlatby = DateTimeCz::createFromMysql($row['datum']);
                    // česky „23. 7.“, anglicky „23 July“
                    $datum = (DatumVJazyce::podleFormatuZeSablony($datumPlatby, 'FORMAT_DATUM_LETOS', $jazyk)
                              ?? $datumPlatby->formatDatumLetos()) . ' ';
                }
                $nazev = $datum . $row['popis'];
                $this->log(
                    nazev: $nazev,
                    castka: $row['cena'],
                    kategorie: self::PLATBA,
                    idPolozky: null,
                );
                $this->logPolozkaProBfgr(
                    nazev: $nazev,
                    pocet: 1,
                    priceAfterDiscountDto: new PriceAfterDiscountDto(
                        finalPrice: -(float)$row['cena'],
                        discount: 0,
                    ),
                    typ: self::PLATBA,
                    kodPredmetu: '',
                    idPredmetu: '',
                );
            }
            $this->sumyPlatebVRocich[$rocnik] = self::zaokouhli($sumaPlateb);
        }

        return $this->sumyPlatebVRocich[$rocnik];
    }

    private function dobrovolneVstupnePrehled(): array
    {
        if ($this->dobrovolneVstupnePrehled === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiShop();
            }
        }

        return $this->dobrovolneVstupnePrehled;
    }

    /**
     * Započítá do mezisoučtů nákupy v eshopu
     */
    private function zapoctiShop(): void
    {
        if (!empty($this->zapocteno[__FUNCTION__])) {
            throw new \RuntimeException(
                sprintf('Započítání %s již proběhlo.', __FUNCTION__),
            );
        }
        $this->cenaUbytovani                  = 0.0;
        $this->cenaVstupne                    = 0.0;
        $this->cenaVstupnePozde               = 0.0;
        $this->cenaPredmetu                   = 0.0;
        $this->cenaStravy                     = 0.0;
        $this->proplacenyBonusZaVedeniAktivit = 0.0;
        $this->dobrovolneVstupnePrehled       = [];
        $this->polozkyProBfgr                 ??= [];

        $o = dbQuery('
      SELECT predmety.id_predmetu, predmety.nazev, nakupy.cena_nakupni, predmety.typ, predmety.ubytovani_den, predmety.model_rok, predmety.kod_predmetu
      FROM shop_nakupy AS nakupy
      JOIN shop_predmety AS predmety ON nakupy.id_predmetu = predmety.id_predmetu
      WHERE nakupy.id_uzivatele = $0 AND nakupy.rok = $1
      ORDER BY nakupy.cena_nakupni -- od nejlevnějších kvůli aplikaci slev na trička
    ', [$this->u->id(), $this->systemoveNastaveni->rocnik()]);

        $soucty = [];
        /* Přihláška umí mít jen jedno vstupné (jeden slider s absolutní částkou), takže víc řádků
           téhož vstupného je anomálie dat — nejspíš souběh dvou odeslání formuláře. Je to jeden a
           týž příspěvek zapsaný vícekrát, ne víc příspěvků, takže se nesmí sečíst ani dvakrát
           vypsat; přebytečné řádky zahazujeme rovnou. Po souběhu jsou obě částky stejné, takže je
           jedno která projde; tady je to ta nejnižší, protože řádky chodí seřazené vzestupně podle
           ceny (kvůli slevám na trička). */
        $zpracovaneVstupne = [];
        foreach ($o as $r) {
            if ($r[PredmetSql::TYP] == TypPredmetu::VSTUPNE) {
                if (isset($zpracovaneVstupne[$r[PredmetSql::ID_PREDMETU]])) {
                    continue;
                }
                $zpracovaneVstupne[$r[PredmetSql::ID_PREDMETU]] = true;
            }
            $priceAfterDiscountDto = $this->cenik()->cena($r);
            $cena                  = $priceAfterDiscountDto->finalPrice;
            // započtení ceny
            if ($r[PredmetSql::TYP] == TypPredmetu::UBYTOVANI) {
                $this->cenaUbytovani += $cena;
            } elseif ($r[PredmetSql::TYP] == TypPredmetu::VSTUPNE) {
                if (Predmet::jeToVstupnePozde((int)$r[PredmetSql::TYP], $r[PredmetSql::KOD_PREDMETU])) {
                    $this->cenaVstupnePozde = $cena;
                } else {
                    $this->cenaVstupne = $cena;
                }
                $this->dobrovolneVstupnePrehled = $this->formatujProLog(
                    nazev: "{$r[PredmetSql::NAZEV]} $cena.-",
                    castka: $cena,
                    kategorie: (int)$r[PredmetSql::TYP],
                    poradiVKategorii: self::PORADI_POLOZKY,
                    poradiVPodkategorii: 0,
                    idPolozky: (int)$r[PredmetSql::ID_PREDMETU],
                );
            } elseif ($r[PredmetSql::TYP] == TypPredmetu::PROPLACENI_BONUSU) {
                $this->proplacenyBonusZaVedeniAktivit += $cena;
            } else {
                if ($r[PredmetSql::TYP] == TypPredmetu::JIDLO) {
                    $this->cenaStravy += $cena;
                } elseif (in_array($r[PredmetSql::TYP], [TypPredmetu::PREDMET, TypPredmetu::TRICKO])) {
                    $this->cenaPredmetu += $cena;
                } elseif ($r[PredmetSql::TYP] != TypPredmetu::PARCON) {
                    throw new NeznamyTypPredmetu(
                        "Neznámý typ předmětu " . var_export($r[PredmetSql::TYP], true) . ': ' . var_export($r, true),
                    );
                }
            }
            $r['nazev'] = NazevPredmetuProBfgr::sRokemModelu(
                (string) $r['nazev'],
                $r[PredmetSql::MODEL_ROK] ? (int) $r[PredmetSql::MODEL_ROK] : null,
                $this->systemoveNastaveni->rocnik(),
            );

            $this->logPolozkaProBfgr((string)$r['nazev'], 1, $priceAfterDiscountDto, (int)$r[PredmetSql::TYP], $r[PredmetSql::KOD_PREDMETU], $r[PredmetSql::ID_PREDMETU]);

            // logování do výpisu
            if (in_array($r[PredmetSql::TYP], [TypPredmetu::PREDMET, TypPredmetu::TRICKO])) {
                $soucty[$r[PredmetSql::ID_PREDMETU]]['nazev'] = $r['nazev'];
                $soucty[$r[PredmetSql::ID_PREDMETU]]['typ']   = $r[PredmetSql::TYP];
                $soucty[$r[PredmetSql::ID_PREDMETU]]['pocet'] = ($soucty[$r[PredmetSql::ID_PREDMETU]]['pocet'] ?? 0) + 1;
                $soucty[$r[PredmetSql::ID_PREDMETU]]['suma']  = ($soucty[$r[PredmetSql::ID_PREDMETU]]['suma'] ?? 0) + $cena;
            } elseif ($r[PredmetSql::TYP] == TypPredmetu::VSTUPNE) {
                $this->logStrukturovane((string)$r['nazev'], 1, $cena, $r[PredmetSql::TYP]);
                $this->logb($r['nazev'], $cena, self::VSTUPNE);
            } elseif ($r[PredmetSql::TYP] == TypPredmetu::UBYTOVANI) {
                $this->logStrukturovane((string)$r['nazev'], 1, $cena, $r[PredmetSql::TYP]);
                $this->log(
                    nazev: $r['nazev'],
                    castka: $cena,
                    kategorie: $r[PredmetSql::TYP] !== null
                        ?
                        (int)$r[PredmetSql::TYP]
                        : null,
                    idPolozky: $r[PredmetSql::ID_PREDMETU],
                    poradiVPodkategorii: $r[PredmetSql::UBYTOVANI_DEN],
                );
            } elseif ($r[PredmetSql::TYP] != TypPredmetu::PROPLACENI_BONUSU) {
                $this->logStrukturovane((string)$r['nazev'], 1, $cena, $r[PredmetSql::TYP]);
                $this->log(
                    nazev: $r['nazev'],
                    castka: $cena,
                    kategorie: $r[PredmetSql::TYP] !== null
                        ?
                        (int)$r[PredmetSql::TYP]
                        : null,
                    idPolozky: $r[PredmetSql::ID_PREDMETU],
                );
            }
        }

        foreach ($soucty as $idPredmetu => $predmet) {
            $this->logStrukturovane((string)$predmet['nazev'], (int)$predmet['pocet'], (float)$predmet['suma'], $predmet['typ']);
            // dvojmezera kvůli řazení
            $this->log(
                nazev: $predmet['nazev'] . '  ' . $predmet['pocet'] . '×',
                castka: $predmet['suma'],
                kategorie: (int)$predmet['typ'],
                idPolozky: $idPredmetu,
            );
        }
        $this->zapocteno[__FUNCTION__] = true;
    }

    /**
     * Započítá ručně zadané slevy z tabulky slev.
     */
    private function zapoctiSlevy(): void
    {
        if (!empty($this->zapocteno[__FUNCTION__])) {
            throw new \RuntimeException(
                sprintf('Započítání %s již proběhlo.', __FUNCTION__),
            );
        }
        $this->slevaObecna          = 0.0;
        $this->bonusZaAktivity ??= 0.0;

        $q = dbQuery('
            SELECT castka, poznamka
            FROM slevy
            WHERE id_uzivatele = $0 AND rok = $1
            ', [$this->u->id(), ROCNIK],
        );

        foreach ($q as $sleva) {
            $this->slevaObecna += (float)$sleva[SlevySqlStruktura::CASTKA];
        }

        $q = dbQuery('
            SELECT castka, id_akce, id_nakupu
            FROM discounts_generated
            WHERE id_uzivatele = $0 AND rok = $1 AND id_akce is null
            ', [$this->u->id(), ROCNIK],
        );

        foreach ($q as $sleva) {
            $this->slevaObecna += (float)$sleva[SlevySqlStruktura::CASTKA];
        }

        $this->zapocteno[__FUNCTION__] = true;
    }

    /**
     * Započítá do mezisoučtů slevy za organizované aktivity
     */
    private function zapoctiVedeniAktivit(): void
    {
        if (!empty($this->zapocteno[__FUNCTION__])) {
            throw new \RuntimeException(
                sprintf('Započítání %s již proběhlo.', __FUNCTION__),
            );
        }
        $this->bonusZaAktivity ??= 0.0;
        if (!$this->u->maPravoNaPoradaniAktivit()) {
            return;
        }
        if ($this->u->nemaPravoNaBonusZaVedeniAktivitAniUcastNaTechnicke()) {
            return;
        }
        if (!$this->u->gcPrihlasen()) {
            return; // pokud se například odhlásí těsně před GC
        }
        foreach (Aktivita::zOrganizatora($this->u, $this->systemoveNastaveni) as $a) {
            // Internal activities (technical, brigadnicka) don't give leadership bonuses
            // if (TypAktivity::jeInterniDleId($a->typId())) {
            //     continue; // TODO needed ?
            // }
            $this->bonusZaAktivity += self::bonusZaAktivitu($a, $this->systemoveNastaveni);
        }
        $this->zapocteno[__FUNCTION__] = true;
    }

    /**
     * Započítá do mezisoučtů zůstatek z minulých let
     */
    private function zapoctiZustatekZPredchozichRocniku(): void
    {
        if (!empty($this->zapocteno[__FUNCTION__])) {
            throw new \RuntimeException(
                sprintf('Započítání %s již proběhlo.', __FUNCTION__),
            );
        }
        $zustatek = $this->zustatekZPredchozichRocniku();
        $this->logb(
            'Zůstatek z minulých let',
            $zustatek,
            self::ZUSTATEK_Z_PREDCHOZICH_LET,
        );
        if ($zustatek != 0.0) {
            $this->logPolozkaProBfgr(
                nazev: t('finance.prehled.zustatek_z_minulych_let'),
                pocet: 1,
                priceAfterDiscountDto: new PriceAfterDiscountDto(
                    finalPrice: -$zustatek,
                    discount: 0,
                ),
                typ: self::ZUSTATEK_Z_PREDCHOZICH_LET,
                kodPredmetu: '',
                idPredmetu: '',
            );
        }
        $this->zapocteno[__FUNCTION__] = true;
    }

    private function aplikujBonusZaVedeniAktivit(float $cena): float
    {
        $puvodniBonusZaVedeniAktivit   = $this->bonusZaAktivity();
        $zbyvajiciBonusZaVedeniAktivit = $puvodniBonusZaVedeniAktivit;
        $zbyvajiciCena                 = $cena;
        ['sleva' => $nevyuzityBonusZaVedeniAktivit] = Cenik::aplikujSlevu(
            cena: $zbyvajiciCena, // ovlivněno zpětně přes referenci !
            sleva: $zbyvajiciBonusZaVedeniAktivit, // ovlivněno zpětně přes referenci !
        );
        $this->nevyuzityBonusZaVedeniAktivit = $nevyuzityBonusZaVedeniAktivit;
        $this->vyuzityBonusZaVedeniAktivit   = $zbyvajiciBonusZaVedeniAktivit - $nevyuzityBonusZaVedeniAktivit;
        /** Do výsledné ceny, respektive celkového stavu, už započítáváme celý bonus za aktivity https://trello.com/c/8SWTdpYl/1069-zobrazen%C3%AD-financ%C3%AD-%C3%BA%C4%8Dastn%C3%ADka */
        $cena -= $this->bonusZaAktivity();

        if ($puvodniBonusZaVedeniAktivit) {
            $this->logb(
                'Bonus za aktivity',
                $puvodniBonusZaVedeniAktivit,
                self::ORGSLEVA,
            );
            $this->logPolozkaProBfgr(
                nazev: t('finance.polozka.bonus_za_aktivity'),
                pocet: 1,
                priceAfterDiscountDto: new PriceAfterDiscountDto(
                    finalPrice: -$puvodniBonusZaVedeniAktivit,
                    discount: 0,
                ),
                typ: self::ORGSLEVA,
                kodPredmetu: '',
                idPredmetu: '',
            );
        }

        return $cena;
    }

    private function aplikujBrigadnickouOdmenu(float $cena): float
    {
        if ($this->brigadnickaOdmena()) {
            $this->logb(
                'Brigádnická odměna',
                $this->brigadnickaOdmena(),
                self::BRIGADNICKA_ODMENA,
            );
            // Stejně jako bonus za vedení aktivit musí odměna dorazit i do BFGR
            // přehledu (Accounting::getPersonalFinance), ze kterého se skládá
            // admin i webový přehled financí a zůstatek – jinak v něm chybí
            // řádek i vliv na zůstatek.
            $this->logPolozkaProBfgr(
                nazev: t('finance.polozka.brigadnicka_odmena'),
                pocet: 1,
                priceAfterDiscountDto: new PriceAfterDiscountDto(
                    finalPrice: -$this->brigadnickaOdmena(),
                    discount: 0,
                ),
                typ: self::BRIGADNICKA_ODMENA,
                kodPredmetu: '',
                idPredmetu: '',
            );
        }

        return $cena - $this->brigadnickaOdmena();
    }

    private function aplikujObecnouSlevu(float $cena): float
    {
        $puvodniObecnaSleva   = $this->slevaObecna();
        $zbyvajiciObecnaSleva = $puvodniObecnaSleva;
        ['cena' => $cena, 'sleva' => $nevyuzitaObecnaSleva] = Cenik::aplikujSlevu(
            cena: $cena, // ovlivněno zpětně přes referenci !
            sleva: $zbyvajiciObecnaSleva, // ovlivněno zpětně přes referenci !
        );

        if ($puvodniObecnaSleva > 0) {
            $this->logb('Obecné slevy', $puvodniObecnaSleva, self::PRIPSANE_SLEVY);
        }

        if ((float)$nevyuzitaObecnaSleva !== 0.0) {
            $vyuzitaSlevaObecna = $zbyvajiciObecnaSleva - $nevyuzitaObecnaSleva;
            $this->logb(
                'Sleva',
                $vyuzitaSlevaObecna,
                self::PRIPSANE_SLEVY,
            );
            $this->log(
                nazev: '<i>Nevyužitá sleva ' . $nevyuzitaObecnaSleva . '</i>',
                castka: '&nbsp;',
                kategorie: self::PRIPSANE_SLEVY,
                idPolozky: null,
            );
        }

        $aplikovanaSleva = $puvodniObecnaSleva - $nevyuzitaObecnaSleva;
        if ($aplikovanaSleva > 0) {
            $this->logPolozkaProBfgr(
                nazev: t('finance.polozka.sleva'),
                pocet: 1,
                priceAfterDiscountDto: new PriceAfterDiscountDto(
                    finalPrice: -$aplikovanaSleva,
                    discount: 0,
                ),
                typ: self::PRIPSANE_SLEVY,
                kodPredmetu: '',
                idPredmetu: '',
            );
        }

        return $cena;
    }

    /**
     * @return float zůstatek na účtu z minulých GC
     */
    public function zustatekZPredchozichRocniku(): float
    {
        return $this->zustatekZPredchozichRocniku;
    }

    public function kategorieNeplatice(): KategorieNeplatice
    {
        if ($this->kategorieNeplatice === null) {
            $this->kategorieNeplatice = KategorieNeplatice::vytvorProNadchazejiciVlnuZGlobals(
                $this->u,
                $this->systemoveNastaveni,
            );
        }

        return $this->kategorieNeplatice;
    }

    // 2026 - zavedeny poukazy na slevu na jednu (nejdražší) aktivitu zdarma. Vzhledem k tomu že shop je shitfest, tak raději budeme dávat explicitní slevu, stejně se to za rok smaže
    public function prepoctiSlevuNaJednuAktivitu(): void
    {
        if (!$this->u->maPravo(Pravo::JEDNA_AKTIVITA_ZDARMA))
        {
            // právo bylo odebráno (nebo ho nikdy neměl) -> zruš případný zbylý poukaz
            $this->smazPoukazNaJednuAktivitu();

            return;
        }

        $aktivity = $this->u->zapsaneAktivity();
        $nejdrazsiPrihlasena = 0;
        foreach ($aktivity as $a) {
            // poukaz proplácí jednu reálně placenou aktivitu; technické a brigádnické
            // se účastníkovi neúčtují (jdou do bonusu/odměny vypravěče), takže je nesmí
            // určovat hodnotu poukazu
            if ($a->typ()->jeInterni()) {
                continue;
            }
            if ($a->cenaZaklad() > $nejdrazsiPrihlasena) {
                $nejdrazsiPrihlasena = $a->cenaZaklad();
            }
        }

        if ($this->u->maPravo(Pravo::AKTIVITY_ZDARMA))
        {
            $nejdrazsiPrihlasena = 0;
        } elseif ($this->u->maPravo(Pravo::CASTECNA_SLEVA_NA_AKTIVITY))
        {
            $nejdrazsiPrihlasena = round($nejdrazsiPrihlasena / 100 * (100 - Finance::CASTECNA_SLEVA_PROCENT));
        }

        if ($nejdrazsiPrihlasena > 0) {
            if (dbRecordExists('slevy', [
                'id_uzivatele' => $this->u->id(),
                'poznamka' => self::POZNAMKA_POUKAZ_JEDNA_AKTIVITA,
                'rok' => ROCNIK,
                'provedl' => Uzivatel::SYSTEM,
                ]))
            {
                dbQuery('UPDATE slevy SET castka = $0, provedeno = current_timestamp() WHERE id_uzivatele = $1 and poznamka = $2 and rok = $3 and provedl = $4', [
                    $nejdrazsiPrihlasena,
                    $this->u->id(),
                    self::POZNAMKA_POUKAZ_JEDNA_AKTIVITA,
                    ROCNIK,
                    \Uzivatel::SYSTEM
                ]);
            } else {
                dbQuery('INSERT INTO slevy (id_uzivatele, castka, poznamka, rok, provedl) VALUES ($0, $1, $2, $3, $4)', [
                    $this->u->id(),
                    $nejdrazsiPrihlasena,
                    self::POZNAMKA_POUKAZ_JEDNA_AKTIVITA,
                    ROCNIK,
                    \Uzivatel::SYSTEM
                ]);
            }
        } else
        {
            $this->smazPoukazNaJednuAktivitu();
        }
    }

    private function smazPoukazNaJednuAktivitu(): void
    {
        dbQuery('DELETE FROM slevy WHERE id_uzivatele = $0 and poznamka = $1 and rok = $2 and provedl = $3', [
            $this->u->id(),
            self::POZNAMKA_POUKAZ_JEDNA_AKTIVITA,
            ROCNIK,
            \Uzivatel::SYSTEM,
        ]);
    }

    /**
     * Hromadně přepočítá poukaz „jedna aktivita zdarma“ všem aktuálním držitelům
     * práva. Běžně se poukaz přepočítává sám při změně role / přihlášky; tahle
     * metoda je pro ruční opravu (po změně cen aktivit nebo při chybě).
     * Vrací počet zpracovaných uživatelů.
     */
    public static function prepocitejVsechnyPoukazyNaJednuAktivitu(): int
    {
        // Zpracujeme nejen aktuální držitele práva (přepočet hodnoty), ale i ty,
        // kdo už jen mají zbylý poukaz v `slevy` – těm právo mohlo být odebráno
        // dřív, než existovala logika mazání, takže mají osiřelý řádek bez nároku.
        // prepoctiSlevuNaJednuAktivitu() pak u nich poukaz smaže.
        $idsUzivatelu = dbOneArray('
            SELECT platne_role_uzivatelu.id_uzivatele
            FROM platne_role_uzivatelu
            JOIN prava_role ON prava_role.id_role = platne_role_uzivatelu.id_role
            WHERE prava_role.id_prava = $0
            UNION
            SELECT slevy.id_uzivatele
            FROM slevy
            WHERE slevy.poznamka = $1 AND slevy.rok = $2 AND slevy.provedl = $3
        ', [Pravo::JEDNA_AKTIVITA_ZDARMA, self::POZNAMKA_POUKAZ_JEDNA_AKTIVITA, ROCNIK, \Uzivatel::SYSTEM]);

        // Hromadné načtení jedním dotazem místo zId() v cyklu (N+1). Smazaný/sloučený
        // uživatel, na kterého ukazuje osiřelý řádek v `slevy`, se v zIds() prostě
        // neobjeví – přeskočíme ho, ať jednorázový přepočet (i v migraci) nespadne.
        $prepocitano = 0;
        foreach (\Uzivatel::zIds($idsUzivatelu) as $uzivatel) {
            $uzivatel->finance()->prepoctiSlevuNaJednuAktivitu();
            $prepocitano++;
        }

        return $prepocitano;
    }

    public function dejQrKodProCeskouPlatbu(): ResultInterface
    {
        $qrPlatba = QrPlatba::dejQrProTuzemskouPlatbu(
            $this->dejCastkuProQrPlatbuVCzk(),
            $this->u->id(),
        );

        return $qrPlatba->dejQrObrazek();
    }

    public function dejQrKodProSlovenskouPlatbu(): ResultInterface
    {
        $qrPlatba = QrPlatba::dejQrProSlovenskouPlatbu(
            $this->dejCastkuProQrPlatbuVEurech(),
            $this->u->id(),
            IBAN,
        );

        return $qrPlatba->dejQrObrazek();
    }

    public function dejQrKodProSepaPlatbu(): ResultInterface
    {
        $qrPlatba = QrPlatba::dejQrProSepaPlatbu(
            $this->dejCastkuProQrPlatbuVEurech(),
            $this->u->id(),
        );

        return $qrPlatba->dejQrObrazek();
    }

    public function dejQrKodProPlatbu(): ?ResultInterface
    {
        return match ($this->u->stat()) {
            Stat::CZ => $this->dejQrKodProCeskouPlatbu(),
            Stat::SK => $this->dejQrKodProSlovenskouPlatbu(),
            default => null,
        };
    }

    /**
     * Kterou QR platbu (cz, sk, sepa) nabídnout uživateli jako první, podle jeho státu.
     * Koruny ze slovenské banky nejdou přes SEPA, odcházejí jako zahraniční platba
     * a banka nám za jejich přijetí strhne poplatek, proto Slovák dostane Pay by Square v eurech.
     */
    public function dejVychoziTypQrPlatby(): string
    {
        return self::dejVychoziTypQrPlatbyProStat($this->u->stat());
    }

    public static function dejVychoziTypQrPlatbyProStat(?string $kodStatu): string
    {
        return match ($kodStatu) {
            Stat::CZ => 'cz',
            Stat::SK => 'sk',
            default => 'sepa',
        };
    }

    private function dejCastkuProQrPlatbuVCzk(): float
    {
        return $this->stav() >= 0
            ? 0.1
            // nulová, respektive dobrovolná platba
            : -$this->stav();
    }

    public function dejCastkuProQrPlatbuVEurech(): float
    {
        return $this->stav() >= 0
            ? 0.1
            // nulová, respektive dobrovolná platba
            : -$this->stav() / KURZ_EURO * self::KURZOVA_REZERVA_EUR_NASOBEK + self::KURZOVA_REZERVA_EUR_FIXNI;
    }

    public function sumaStorna(): float
    {
        if ($this->sumaStorna === null) {
            if (!$this->prepocitavam) {
                $this->prepocti();
            } else {
                $this->zapoctiAktivity();
            }
        }

        return $this->sumaStorna;
    }

    private function cenik(): Cenik
    {
        if ($this->cenik === null) {
            $this->cenik = new Cenik(
                $this->u,
                $this,
                $this->systemoveNastaveni,
            );
        }

        return $this->cenik;
    }

    private function prepocti(): void
    {
        $this->prepocitavam = true;

        try {
            if (!empty($this->zapocteno[__FUNCTION__])) {
                throw new \RuntimeException(
                    sprintf('Započítání %s již proběhlo.', __FUNCTION__),
                );
            }
            $this->zapoctiVedeniAktivit();
            $this->zapoctiSlevy();

            $this->zapoctiAktivity();
            $this->zapoctiShop();
            $this->zapoctiZustatekZPredchozichRocniku();

            $cena =
                $this->cenaPredmetu()
                + $this->cenaStravy()
                + $this->cenaUbytovani()
                + $this->cenaAktivit();

            $cena = $cena
                    + $this->cenaVstupne()
                    + $this->cenaVstupnePozde();

            $cena = $this->aplikujObecnouSlevu($cena);

            $this->logb('Celková cena', $cena, self::CELKOVA);

            /** bonusy a odměny nechceme v zobrazované Celkové ceně https://trello.com/c/8SWTdpYl/1069-zobrazen%C3%AD-financ%C3%AD-%C3%BA%C4%8Dastn%C3%ADka */
            $cena = $this->aplikujBonusZaVedeniAktivit($cena);
            $cena = $this->aplikujBrigadnickouOdmenu($cena);

            $this->stav = self::zaokouhli(
                -$cena
                + $this->sumaPlateb()
                + $this->zustatekZPredchozichRocniku,
            );

            $this->logb('Aktivity', $this->cenaAktivit(), self::AKTIVITY);
            $this->logb('Ubytování', $this->cenaUbytovani(), self::UBYTOVANI);
            $this->logb('Předměty a strava', $this->cenaPredmetyAStrava(), self::PREDMETY_STRAVA);
            $this->logb('Připsané platby', $this->sumaPlateb(), self::PLATBA);
            $this->logb('Stav financí', $this->stav(), self::VYSLEDNY);
            if ($this->kategorieNeplatice()?->melByBytOdhlasen()) {
                $this->logb(
                    '<span style="color: darkred">Bude odhlášen jako neplatič kategorie</span>',
                    $this->kategorieNeplatice()->ciselnaKategoriiNeplatice(),
                    self::KATEGORIE_NEPLATICE,
                );
            }

            $this->zapocteno[__FUNCTION__] = true;
        } finally {
            $this->prepocitavam = false;
        }
    }

    private static function cpm_kategorie_razeni(int $kategorie): int
    {
        return match ($kategorie) {
            2       => 4,
            3       => 2,
            4       => 3,
            default => $kategorie,
        };
    }

    /** Porovnávání k řazení php 4 style :/ */
    private function cmp(
        array $a,
        array $b,
    ): int | float {
        // podle typu
        if ($a['kategorie'] !== $b['kategorie']) {
            $podleKategorii = Finance::cpm_kategorie_razeni((int)$a['kategorie'])
                              - Finance::cpm_kategorie_razeni((int)$b['kategorie']);
            if ($podleKategorii !== 0) {
                return $podleKategorii;
            }
        }
        if ($a['poradi_v_kategorii'] !== $b['poradi_v_kategorii']) {
            $razeniVKategorii = (int)$a['poradi_v_kategorii'] - (int)$b['poradi_v_kategorii'];
            if ($razeniVKategorii !== 0) {
                return $razeniVKategorii;
            }
        }
        if ($a['poradi_v_podkategorii'] !== $b['poradi_v_podkategorii']) {
            $razeniVPodkategorii = (int)$a['poradi_v_podkategorii'] - (int)$b['poradi_v_podkategorii'];
            if ($razeniVPodkategorii !== 0) {
                return $razeniVPodkategorii;
            }
        }
        // podle názvu
        if ($a['nazev'] !== $b['nazev']) {
            $o = strcmp(strip_tags((string)$a['nazev']), strip_tags((string)$b['nazev']));
            if ($o) {
                return $o;
            }
        }
        if ($a['castka'] !== $b['castka']) {
            // podle ceny (může obsahovat HTML, například '<b>0</b>')
            $dleCastky = (float)strip_tags($a['castka']) <=> (float)strip_tags($b['castka']);
            if ($dleCastky !== 0) {
                return $dleCastky;
            }
        }

        return $a['id_polozky'] <=> $b['id_polozky'];
    }

    private function logPolozkaProBfgr(
        string                $nazev,
        int                   $pocet,
        PriceAfterDiscountDto $priceAfterDiscountDto,
        int                   $typ,
        string               $kodPredmetu,
        string               $idPredmetu,
    ): void {
        if (!$this->logovat) {
            return;
        }
        $this->polozkyProBfgr   ??= [];
        $this->polozkyProBfgr[] = new PolozkaProBfgr(
            nazev: trim($nazev),
            pocet: $pocet,
            castka: (float)$priceAfterDiscountDto->finalPrice,
            sleva: (float)$priceAfterDiscountDto->discount,
            typ: $typ,
            kodPredmetu: $kodPredmetu,
            idPredmetu: $idPredmetu,
        );
    }

    private function logStrukturovane(
        string       $nazev,
        int          $pocet,
        ?float       $castka,
        int | string $typ,
    ): void {
        if (!$this->logovat) {
            return;
        }
        $this->strukturovanyPrehled   ??= [];
        $this->strukturovanyPrehled[] = [
            'nazev'  => trim($nazev),
            'pocet'  => $pocet,
            'castka' => $castka,
            'typ'    => (int)$typ,
        ];
    }

    /**
     * Zaloguje do seznamu nákupů položku (pokud je logování zapnuto)
     */
    private function log(
        string                      $nazev,
        null | string | float | int $castka,
        ?int                        $kategorie,
        ?int                        $idPolozky,
        int                         $poradiVKategorii = self::PORADI_POLOZKY,
        ?int                        $poradiVPodkategorii = 0,
    ): void {
        if (!$this->logovat) {
            return;
        }
        $this->prehled ??= [];
        // přidání
        $this->prehled[] = $this->formatujProLog(
            $nazev,
            $castka,
            $kategorie,
            $poradiVKategorii,
            $poradiVPodkategorii,
            $idPolozky,
        );
    }

    private function formatujProLog(
        string                      $nazev,
        null | string | float | int $castka,
        ?int                        $kategorie,
        int                         $poradiVKategorii,
        ?int                        $poradiVPodkategorii,
        ?int                        $idPolozky,
    ): array {
        if (is_numeric($castka)) {
            $castka = self::zaokouhli($castka);
        }

        return [
            'nazev'                 => $nazev,
            'castka'                => $castka,
            'kategorie'             => $kategorie,
            'poradi_v_kategorii'    => $poradiVKategorii,
            'poradi_v_podkategorii' => $poradiVPodkategorii,
            'id_polozky'            => $idPolozky,
        ];
    }

    /**
     * Zaloguje zvýrazněný záznam
     */
    private function logb(
        $nazev,
        $castka,
        int $kategorie,
        int $poradiNadpisu = self::PORADI_NADPISU,
        ?int $idPolozky = null,
    ): void {
        $castka = self::zaokouhli($castka);

        $this->log(
            nazev: "<b>$nazev</b>",
            castka: "<b>$castka</b>",
            kategorie: $kategorie,
            idPolozky: $idPolozky,
            poradiVKategorii: $poradiNadpisu,
        );
    }
}
