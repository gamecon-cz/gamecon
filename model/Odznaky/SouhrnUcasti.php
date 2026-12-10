<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

use Gamecon\Aktivita\StavAktivity;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Aktivita\TypAktivity;
use Gamecon\Role\Role;

/**
 * Souhrn toho, co uživatel na GameConech zažil, spočítaný z historie v databázi (žádná vlastní tabulka).
 *
 * Co se počítá:
 * - Ročník: uživatel má roli „přítomen“ daného ročníku (eviduje se spolehlivě od roku 2010, za rok 2009
 *   ji má jen zlomek tehdejších účastníků), nebo má v tom ročníku aspoň jednu započtenou aktivitu
 *   s odkliknutou docházkou: koho vypravěč odklikl, ten tam byl, i když roli nedostal.
 *   Ročník, ve kterém jen vedl aktivitu, ročníkem účasti není: mezi organizátory aktivit jsou i lidé,
 *   kteří na GameCon nepřijeli (bez registrace), a vedení se u jednotlivce nepotvrzuje.
 * - Účast na aktivitě: přihlášení ve stavu „dorazil“ nebo „dorazil jako náhradník“.
 *   Docházka se takhle eviduje až od roku 2012 a ani potom ne u všeho (přednášky, doprovodný program,
 *   deskoherna, starší mistrovství v DrD). Přihlášení, které zůstalo ve stavu „přihlášen“, se proto
 *   počítá jako účast, když má uživatel roli „přítomen“ toho ročníku (roli, ne ročník odvozený z docházky);
 *   v letošním ročníku navíc až ve chvíli, kdy je aktivita zamčená nebo uzavřená a skončila.
 * - Přihlášení na aktivitu, kterou uživatel sám vede, účast není v žádném stavu: je to vedená aktivita.
 * - Kola jednoho turnaje (stejné id_turnaje) jsou jedna aktivita: v počtu aktivit, v počtech za ročník
 *   i za linii. Hodiny jsou součet všech kol. Ročník a linii má turnaj podle svého prvního kola.
 *   Instance jedné aktivity (patri_pod) zůstávají každá zvlášť.
 * - Interní typy (systémová, technická, brigádnická) se nepočítají ani hráči, ani vypravěči.
 * - Vedená aktivita: uživatel je mezi jejími organizátory, aktivita není rozpracovaný návrh,
 *   má čas a už skončila (minulý ročník, nebo letošní s koncem v minulosti). Od roku 2014 se nepočítá
 *   ani aktivita, která zůstala jen publikovaná nebo připravená (neproběhla); do roku 2013 v těch
 *   stavech zůstávaly i aktivity, které proběhly.
 * - Linie, kterou vede: linie s aspoň jednou započtenou vedenou aktivitou, nebo s letošní aktivitou, u které je
 *   mezi organizátory, i když ještě neproběhla, je jen publikovaná nebo zatím nemá čas (rozpracovaný návrh ne).
 *   Do počtů vedených aktivit se taková letošní aktivita nepočítá, jen se na tu linii nezve jako na novou.
 * - Turnaj: aktivita linií turnajů v deskovkách, mistrovství v DrD, D&D/JaD a Legend klubu dobrodruhů;
 *   kola jednoho turnaje jsou jeden turnaj. Dvoudílná aktivita jiné linie se společným id_turnaje
 *   je jedna aktivita, ale turnaj to není.
 * - Týmová aktivita: aktivita s příznakem týmové; kola jednoho turnaje jsou jedna.
 */
class SouhrnUcasti
{
    /**
     * Ročníky, které se nekonaly; nepřerušují sérii ročníků v řadě
     */
    public const ROCNIKY_BEZ_GAMECONU = [2020];

    private const array TYPY_MIMO_HISTORII = [TypAktivity::SYSTEMOVA, TypAktivity::TECHNICKA, TypAktivity::BRIGADNICKA];

    /**
     * Linie, jejichž aktivity jsou turnaje; sdílené id_turnaje samo turnaj nedělá (dvoudílné RPG, wargaming)
     */
    private const array TYPY_TURNAJU = [TypAktivity::TURNAJ_V_DESKOVKACH, TypAktivity::DRD, TypAktivity::DND, TypAktivity::LKD];

    /**
     * Od tohoto ročníku znamená stav publikovaná / připravená, že aktivita neproběhla;
     * v roce 2013 a dřív v nich zůstávaly i aktivity, které proběhly
     */
    private const int PRVNI_ROCNIK_SE_SPOLEHLIVYM_STAVEM = 2014;

    private const array STAVY_NEPROBEHLE_AKTIVITY = [StavAktivity::PUBLIKOVANA, StavAktivity::PRIPRAVENA];

    /**
     * Delší „aktivita“ je chyba v čase nebo celodenní herna, do hodin by jen zkreslovala
     */
    private const float NEJVIC_HODIN_ZA_AKTIVITU = 24.0;

    /**
     * @var list<int> ročníky s rolí „přítomen“ nebo se započtenou aktivitou, vzestupně
     */
    private array $rocniky;

    /**
     * @var array<int, true> ročník => true, jen ročníky s rolí „přítomen“
     */
    private array $rocnikySRoliPritomnosti = [];

    private int $pocetAktivit = 0;

    private float $pocetHodin = 0.0;

    /**
     * @var array<int, int> ročník => počet aktivit
     */
    private array $pocetAktivitPodleRocniku = [];

    /**
     * @var array<int, int> ID typu => počet aktivit
     */
    private array $pocetAktivitPodleTypu = [];

    /**
     * @var array<int, float> ID typu => hodiny
     */
    private array $pocetHodinPodleTypu = [];

    /**
     * @var array<int, array<int, true>> ID typu => ročníky
     */
    private array $rocnikyPodleTypu = [];

    /**
     * @var array<int, array<int, true>> ročník => ID typů
     */
    private array $typyPodleRocniku = [];

    private int $pocetNaskokuJakoNahradnik = 0;

    /**
     * @var array<string, true>
     */
    private array $turnaje = [];

    /**
     * @var array<string, true>
     */
    private array $tymoveAktivity = [];

    /**
     * @var array<int, true> ID typu => true, linie s jakýmkoli letošním přihlášením, i ještě nezapočteným
     */
    private array $linieSLetosniPrihlaskou = [];

    private int $pocetVedenychAktivit = 0;

    /**
     * @var array<int, int> ročník => počet vedených aktivit
     */
    private array $pocetVedenychPodleRocniku = [];

    /**
     * @var array<int, int> ID typu => počet vedených aktivit
     */
    private array $pocetVedenychPodleTypu = [];

    /**
     * @var array<int, true> ID typu => true, linie s jakoukoli letošní vedenou aktivitou, i ještě nezapočtenou
     */
    private array $linieSLetosnimVedenim = [];

    /**
     * @var list<UcastVLinii>|null
     */
    private ?array $linie = null;

    /**
     * @var array<int, TypAktivity> ID typu => typ, bez interních
     */
    private array $vsechnyLinie = [];

    /**
     * Načte historii uživatele čtyřmi dotazy (ročníky, účasti, vedené aktivity, typy aktivit).
     *
     * @param \DateTimeInterface|null $ted vůči čemu se pozná, že letošní aktivita už skončila
     */
    public static function nacti(
        int $idUzivatele,
        int $rocnik,
        ?\DateTimeInterface $ted = null,
    ): self {
        $rocniky = dbFetchColumn(<<<'SQL'
SELECT role_seznam.rocnik_role
FROM platne_role_uzivatelu
JOIN role_seznam ON role_seznam.id_role = platne_role_uzivatelu.id_role
WHERE platne_role_uzivatelu.id_uzivatele = $0
    AND role_seznam.typ_role = $1
    AND role_seznam.vyznam_role = $2
    AND role_seznam.rocnik_role <= $3
SQL, [
            0 => $idUzivatele,
            1 => Role::TYP_UCAST,
            2 => Role::VYZNAM_PRITOMEN,
            3 => $rocnik,
        ]);

        $ucasti = dbFetchAll(<<<'SQL'
SELECT akce_seznam.id_akce, akce_seznam.rok, akce_seznam.typ, akce_seznam.zacatek, akce_seznam.konec,
    akce_seznam.teamova, akce_seznam.id_turnaje, akce_seznam.stav, akce_prihlaseni.id_stavu_prihlaseni,
    EXISTS(
        SELECT 1 FROM akce_organizatori
        WHERE akce_organizatori.id_akce = akce_seznam.id_akce
            AND akce_organizatori.id_uzivatele = akce_prihlaseni.id_uzivatele
    ) AS vede_ji
FROM akce_prihlaseni
JOIN akce_seznam ON akce_seznam.id_akce = akce_prihlaseni.id_akce
WHERE akce_prihlaseni.id_uzivatele = $0
    AND akce_prihlaseni.id_stavu_prihlaseni IN ($1)
    AND akce_seznam.rok <= $2
    AND akce_seznam.typ NOT IN ($3)
SQL, [
            0 => $idUzivatele,
            1 => [StavPrihlaseni::PRIHLASEN, StavPrihlaseni::PRIHLASEN_A_DORAZIL, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK],
            2 => $rocnik,
            3 => self::TYPY_MIMO_HISTORII,
        ]);

        $vedene = dbFetchAll(<<<'SQL'
SELECT akce_seznam.id_akce, akce_seznam.rok, akce_seznam.typ, akce_seznam.konec, akce_seznam.stav
FROM akce_organizatori
JOIN akce_seznam ON akce_seznam.id_akce = akce_organizatori.id_akce
WHERE akce_organizatori.id_uzivatele = $0
    AND akce_seznam.rok <= $1
    AND akce_seznam.typ NOT IN ($2)
    AND akce_seznam.stav != $3
    AND (
        akce_seznam.rok = $1
        OR (
            (akce_seznam.rok < $4 OR akce_seznam.stav NOT IN ($5))
            AND akce_seznam.zacatek IS NOT NULL
            AND akce_seznam.konec IS NOT NULL
        )
    )
SQL, [
            0 => $idUzivatele,
            1 => $rocnik,
            2 => self::TYPY_MIMO_HISTORII,
            3 => StavAktivity::NOVA,
            4 => self::PRVNI_ROCNIK_SE_SPOLEHLIVYM_STAVEM,
            5 => self::STAVY_NEPROBEHLE_AKTIVITY,
        ]);

        return new self(
            $rocnik,
            array_map('intval', $rocniky),
            $ucasti,
            $vedene,
            TypAktivity::zVsech(),
            $ted ?? new \DateTimeImmutable(),
        );
    }

    /**
     * Řádky musí být vybrané tak, jak je vybírá {@see self::nacti()}: nejvýš do ročníku $rocnik a bez interních typů,
     * vedené navíc bez rozpracovaných návrhů a z minulých ročníků bez neproběhlých aktivit a jen s časem; to konstruktor
     * znovu nefiltruje. Letošní vedené sem patří všechny kromě rozpracovaných návrhů (i neproběhlé a bez času):
     * linii označí jako vedenou hned, do počtů je konstruktor pustí, až proběhnou.
     *
     * @param list<int>                  $rocnikyPritomnosti ročníky, ve kterých má uživatel roli „přítomen“
     * @param list<array<string, mixed>> $ucasti             řádky přihlášení ve stavech přihlášen / dorazil / náhradník
     *                                                       se sloupci id_akce, rok, typ, zacatek, konec, teamova, id_turnaje,
     *                                                       stav (aktivity), id_stavu_prihlaseni, vede_ji (uživatel je jejím organizátorem)
     * @param list<array<string, mixed>> $vedene             řádky vedených aktivit se sloupci id_akce, rok, typ, konec, stav (aktivity)
     * @param array<TypAktivity>         $typy               všechny typy aktivit
     */
    public function __construct(
        private readonly int $rocnik,
        array $rocnikyPritomnosti,
        array $ucasti,
        array $vedene,
        array $typy,
        \DateTimeInterface $ted,
    ) {
        foreach ($typy as $typ) {
            if (! in_array($typ->id(), self::TYPY_MIMO_HISTORII, true)) {
                $this->vsechnyLinie[$typ->id()] = $typ;
            }
        }
        // uživatel může mít roli přítomnosti jednoho ročníku víckrát (platne_role_uzivatelu), klíč je sloučí
        $this->rocnikySRoliPritomnosti = array_fill_keys($rocnikyPritomnosti, true);

        $tedDb = $ted->format('Y-m-d H:i:s');
        $kolaPodleAktivit = [];
        foreach ($ucasti as $ucast) {
            if ((int) $ucast['rok'] === $rocnik) {
                $this->linieSLetosniPrihlaskou[(int) $ucast['typ']] = true;
            }
            if (! $this->isUcastZapocitana($ucast, $tedDb)) {
                continue;
            }
            $idTurnaje = $ucast['id_turnaje'] ?? null;
            $klic = $idTurnaje !== null
                ? 'turnaj-' . (int) $idTurnaje
                : 'aktivita-' . (int) $ucast['id_akce'];
            $kolaPodleAktivit[$klic][] = $ucast;
        }
        foreach ($kolaPodleAktivit as $klic => $kola) {
            $this->zapocitejAktivitu($klic, $kola);
        }
        ksort($this->pocetAktivitPodleRocniku);
        // koho na aktivitě odklikli, ten na ročníku byl, i bez role přítomnosti; přihláška bez docházky se započte
        // jen v ročníku s rolí, takže ročníky s aktivitou navíc jsou právě ty s odkliknutou docházkou
        $this->rocniky = array_keys($this->rocnikySRoliPritomnosti + $this->pocetAktivitPodleRocniku);
        sort($this->rocniky);

        foreach ($vedene as $vedena) {
            $rok = (int) $vedena['rok'];
            $typ = (int) $vedena['typ'];
            if ($rok === $rocnik) {
                $this->linieSLetosnimVedenim[$typ] = true;
                if (! self::isLetosniVedenaZapocitana($vedena, $rok, $tedDb)) {
                    continue;
                }
            }
            ++$this->pocetVedenychAktivit;
            $this->pocetVedenychPodleRocniku[$rok] = ($this->pocetVedenychPodleRocniku[$rok] ?? 0) + 1;
            $this->pocetVedenychPodleTypu[$typ] = ($this->pocetVedenychPodleTypu[$typ] ?? 0) + 1;
        }
        ksort($this->pocetVedenychPodleRocniku);
    }

    /**
     * Uživatel nemá žádnou historii: nebyl na žádném ročníku, aktivitě a nic nevedl
     */
    public function isPrazdny(): bool
    {
        return $this->rocniky === [] && $this->pocetAktivit === 0 && $this->pocetVedenychAktivit === 0;
    }

    /**
     * Ročník, ke kterému je souhrn spočítaný (letošní)
     */
    public function getRocnik(): int
    {
        return $this->rocnik;
    }

    /**
     * Ročníky, na kterých uživatel byl: má roli „přítomen“, nebo aspoň jednu započtenou aktivitu.
     * Každý ročník z {@see self::getPocetAktivitPodleRocniku()} je mezi nimi.
     *
     * @return list<int> vzestupně
     */
    public function getRocniky(): array
    {
        return $this->rocniky;
    }

    public function getPocetRocniku(): int
    {
        return count($this->rocniky);
    }

    public function getPrvniRocnik(): ?int
    {
        return $this->rocniky[0] ?? null;
    }

    public function getPosledniRocnik(): ?int
    {
        return $this->rocniky === []
            ? null
            : $this->rocniky[count($this->rocniky) - 1];
    }

    /**
     * Nejdelší řada ročníků bez vynechání; ročník, který se nekonal (2020), řadu nepřeruší
     */
    public function getNejdelsiSerieRocniku(): int
    {
        $nejdelsi = 0;
        $serie = 0;
        $predchozi = null;
        foreach ($this->rocniky as $rocnik) {
            $ocekavany = $predchozi === null
                ? null
                : $predchozi + 1;
            while ($ocekavany !== null && in_array($ocekavany, self::ROCNIKY_BEZ_GAMECONU, true)) {
                ++$ocekavany;
            }
            $serie = $rocnik === $ocekavany
                ? $serie + 1
                : 1;
            $nejdelsi = max($nejdelsi, $serie);
            $predchozi = $rocnik;
        }

        return $nejdelsi;
    }

    /**
     * Počet ročníků ({@see self::getRocniky()}) před daným rokem
     */
    public function getPocetRocnikuPred(int $rok): int
    {
        return count(array_filter($this->rocniky, static fn (int $rocnik) => $rocnik < $rok));
    }

    /**
     * Počet aktivit, kterých se zúčastnil jako hráč (bez interních typů a bez těch, které sám vedl);
     * kola jednoho turnaje jsou jedna aktivita
     */
    public function getPocetAktivit(): int
    {
        return $this->pocetAktivit;
    }

    /**
     * Hodiny strávené na aktivitách jako hráč, zaokrouhleně; aktivita bez času nepřidá nic
     */
    public function getPocetHodin(): int
    {
        return (int) round($this->pocetHodin);
    }

    /**
     * @return array<int, int> ročník => počet aktivit, vzestupně podle ročníku; ročník bez aktivity chybí
     */
    public function getPocetAktivitPodleRocniku(): array
    {
        return $this->pocetAktivitPodleRocniku;
    }

    /**
     * Nejvíc aktivit za jediný ročník
     */
    public function getNejvicAktivitZaRocnik(): int
    {
        return $this->pocetAktivitPodleRocniku === []
            ? 0
            : max($this->pocetAktivitPodleRocniku);
    }

    /**
     * Linie, ve kterých byl na aktivitě, od nejhranější; mezi nimi i ty, které už neběží.
     * Při stejném počtu aktivit podle pořadí linie v menu, potom podle názvu (česky) a nakonec podle ID.
     *
     * @return list<UcastVLinii>
     */
    public function getLinie(): array
    {
        if ($this->linie === null) {
            $this->linie = [];
            foreach ($this->pocetAktivitPodleTypu as $idTypu => $pocetAktivit) {
                $typ = $this->vsechnyLinie[$idTypu] ?? null;
                if ($typ === null) {
                    continue;
                }
                $rocniky = array_keys($this->rocnikyPodleTypu[$idTypu]);
                sort($rocniky);
                $this->linie[] = new UcastVLinii($typ, $pocetAktivit, $this->pocetHodinPodleTypu[$idTypu], $rocniky);
            }
            // při shodě počtu podle pořadí v menu, pak podle názvu česky (bajtově by „RPG“ předběhlo „deskohernu“)
            $collator = new \Collator('cs');
            usort(
                $this->linie,
                static fn (UcastVLinii $jedna, UcastVLinii $druha) => [$druha->getPocetAktivit(), (int) $jedna->getLinie()->poradi()]
                    <=> [$jedna->getPocetAktivit(), (int) $druha->getLinie()->poradi()]
                    ?: (int) $collator->compare($jedna->getNazev(), $druha->getNazev())
                    ?: $jedna->getIdLinie() <=> $druha->getIdLinie(),
            );
        }

        return $this->linie;
    }

    /**
     * Všechny typy aktivit kromě interních, i ty, které už neběží a kde uživatel nikdy nebyl.
     *
     * @return array<int, TypAktivity> ID typu => typ
     */
    public function getVsechnyLinie(): array
    {
        return $this->vsechnyLinie;
    }

    /**
     * Počet různých linií, ve kterých byl na aktivitě
     */
    public function getPocetLinii(): int
    {
        return count($this->pocetAktivitPodleTypu);
    }

    public function getPocetAktivitVLinii(int $idTypu): int
    {
        return $this->pocetAktivitPodleTypu[$idTypu] ?? 0;
    }

    /**
     * Nejvíc různých linií za jediný ročník
     */
    public function getNejvicLiniiZaRocnik(): int
    {
        return $this->typyPodleRocniku === []
            ? 0
            : max(array_map('count', $this->typyPodleRocniku));
    }

    /**
     * Na kolik aktivit dorazil jako náhradník; turnaj, kde tak naskočil do víc kol, se počítá jednou
     */
    public function getPocetNaskokuJakoNahradnik(): int
    {
        return $this->pocetNaskokuJakoNahradnik;
    }

    /**
     * Linie, ve kterých má letos jakékoli přihlášení, i když se ještě nepočítá jako účast
     * (aktivita teprve bude, není zamčená ani uzavřená, uživatel zatím není na ročníku přítomen, nebo ji sám vede).
     *
     * @return list<int> ID typů vzestupně
     */
    public function getLinieSLetosniPrihlaskou(): array
    {
        $idTypu = array_keys($this->linieSLetosniPrihlaskou);
        sort($idTypu);

        return $idTypu;
    }

    public function isLetosPrihlasenVLinii(int $idTypu): bool
    {
        return isset($this->linieSLetosniPrihlaskou[$idTypu]);
    }

    /**
     * Počet turnajů (aktivit turnajových linií); kola jednoho turnaje se počítají jednou
     */
    public function getPocetTurnaju(): int
    {
        return count($this->turnaje);
    }

    /**
     * Počet týmových aktivit; kola jednoho turnaje se počítají jednou
     */
    public function getPocetTymovychAktivit(): int
    {
        return count($this->tymoveAktivity);
    }

    /**
     * Počet aktivit, které vedl (bez interních typů) a které už proběhly
     */
    public function getPocetVedenychAktivit(): int
    {
        return $this->pocetVedenychAktivit;
    }

    /**
     * @return array<int, int> ročník => počet vedených aktivit, vzestupně podle ročníku
     */
    public function getPocetVedenychAktivitPodleRocniku(): array
    {
        return $this->pocetVedenychPodleRocniku;
    }

    /**
     * @return list<int> ročníky, ve kterých vedl aspoň jednu aktivitu, vzestupně
     */
    public function getRocnikyVypraveni(): array
    {
        return array_keys($this->pocetVedenychPodleRocniku);
    }

    public function getPocetRocnikuVypraveni(): int
    {
        return count($this->pocetVedenychPodleRocniku);
    }

    /**
     * @return array<int, int> ID typu => počet vedených aktivit
     */
    public function getPocetVedenychAktivitPodleLinii(): array
    {
        return $this->pocetVedenychPodleTypu;
    }

    /**
     * V linii vede nebo vedl aktivitu: má v ní započtenou vedenou aktivitu, nebo letošní, která teprve proběhne
     * (i jen publikovanou nebo zatím bez času; rozpracovaný návrh ne)
     */
    public function isVypravecVLinii(int $idTypu): bool
    {
        return isset($this->pocetVedenychPodleTypu[$idTypu]) || isset($this->linieSLetosnimVedenim[$idTypu]);
    }

    /**
     * Počet ročníků, ve kterých aktivitu vedl a zároveň se zúčastnil jiné jako hráč;
     * přihlášení na aktivitu, kterou sám vede, účast není
     */
    public function getPocetRocnikuHraniIVypraveni(): int
    {
        return count(array_intersect_key($this->pocetVedenychPodleRocniku, $this->pocetAktivitPodleRocniku));
    }

    /**
     * Letošní vedená aktivita se počítá, až skončí; jen publikovaná nebo připravená neproběhla a bez času není co počítat.
     * Minulé ročníky takhle filtruje už dotaz v {@see self::nacti()}.
     *
     * @param array<string, mixed> $vedena řádek letošní vedené aktivity
     */
    private static function isLetosniVedenaZapocitana(
        array $vedena,
        int $rok,
        string $tedDb,
    ): bool {
        $konec = $vedena['konec'] ?? null;
        if ($konec === null || (string) $konec > $tedDb) {
            return false;
        }

        return $rok < self::PRVNI_ROCNIK_SE_SPOLEHLIVYM_STAVEM
            || ! in_array((int) ($vedena['stav'] ?? 0), self::STAVY_NEPROBEHLE_AKTIVITY, true);
    }

    /**
     * @param array<string, mixed> $ucast řádek přihlášení
     */
    private function isUcastZapocitana(
        array $ucast,
        string $tedDb,
    ): bool {
        // aktivita, kterou sám vede, je vedená, ne odehraná (jinak by jedna aktivita stačila na „z obou stran stolu“)
        if ((int) ($ucast['vede_ji'] ?? 0) === 1) {
            return false;
        }
        $stav = (int) $ucast['id_stavu_prihlaseni'];
        if (StavPrihlaseni::dorazilJakoCokoliv($stav)) {
            return true;
        }
        $rok = (int) $ucast['rok'];
        // docházka se u aktivity neevidovala: věříme přihlášce, když má roli přítomnosti toho ročníku
        // (schválně roli, ne $this->rocniky, které se z započtených aktivit teprve skládají)
        if ($stav !== StavPrihlaseni::PRIHLASEN || ! isset($this->rocnikySRoliPritomnosti[$rok])) {
            return false;
        }
        if ($rok < $this->rocnik) {
            return true;
        }
        // letošní: dokud aktivita není zamčená nebo uzavřená, může se na ni ještě kdokoli přihlásit a odhlásit
        if (! in_array((int) ($ucast['stav'] ?? 0), StavAktivity::probehnuteStavy(), true)) {
            return false;
        }
        $konec = $ucast['konec'] ?? null;

        // zamyká se už krátce po začátku, započte se až po konci, stejně jako vedená aktivita
        return $konec !== null && (string) $konec <= $tedDb;
    }

    /**
     * Započte jednu aktivitu: buď jedinou aktivitu, nebo všechna kola jednoho turnaje, na kterých byl.
     *
     * @param list<array<string, mixed>> $kola řádky přihlášení, které se počítají jako účast
     */
    private function zapocitejAktivitu(
        string $klic,
        array $kola,
    ): void {
        // ročník a linii určuje první kolo; kolo bez času až po kolech s časem
        usort(
            $kola,
            static fn (array $jedno, array $druhe) => [! isset($jedno['zacatek']), (string) ($jedno['zacatek'] ?? ''), (int) $jedno['id_akce']]
                <=> [! isset($druhe['zacatek']), (string) ($druhe['zacatek'] ?? ''), (int) $druhe['id_akce']],
        );
        $rok = (int) $kola[0]['rok'];
        $typ = (int) $kola[0]['typ'];
        $hodiny = 0.0;
        $jakoNahradnik = false;
        $tymova = false;
        foreach ($kola as $kolo) {
            $hodiny += self::getHodiny($kolo['zacatek'] ?? null, $kolo['konec'] ?? null);
            $jakoNahradnik = $jakoNahradnik || StavPrihlaseni::dorazilJakoNahradnik((int) $kolo['id_stavu_prihlaseni']);
            $tymova = $tymova || (int) ($kolo['teamova'] ?? 0) === 1;
        }

        ++$this->pocetAktivit;
        $this->pocetHodin += $hodiny;
        $this->pocetAktivitPodleRocniku[$rok] = ($this->pocetAktivitPodleRocniku[$rok] ?? 0) + 1;
        $this->pocetAktivitPodleTypu[$typ] = ($this->pocetAktivitPodleTypu[$typ] ?? 0) + 1;
        $this->pocetHodinPodleTypu[$typ] = ($this->pocetHodinPodleTypu[$typ] ?? 0.0) + $hodiny;
        $this->rocnikyPodleTypu[$typ][$rok] = true;
        $this->typyPodleRocniku[$rok][$typ] = true;
        if ($jakoNahradnik) {
            ++$this->pocetNaskokuJakoNahradnik;
        }
        if (in_array($typ, self::TYPY_TURNAJU, true)) {
            $this->turnaje[$klic] = true;
        }
        if ($tymova) {
            $this->tymoveAktivity[$klic] = true;
        }
    }

    private static function getHodiny(
        ?string $zacatek,
        ?string $konec,
    ): float {
        if ($zacatek === null || $konec === null) {
            return 0.0;
        }
        $hodiny = (strtotime($konec) - strtotime($zacatek)) / 3600;

        return $hodiny > 0 && $hodiny <= self::NEJVIC_HODIN_ZA_AKTIVITU
            ? $hodiny
            : 0.0;
    }
}
