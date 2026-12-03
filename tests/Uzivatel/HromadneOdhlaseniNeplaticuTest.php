<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\HromadneAkceAktivit;
use Gamecon\Aktivita\StavAktivity;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Aktivita\TypAktivity;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Cas\DateTimeGamecon;
use Gamecon\Cas\DateTimeImmutableStrict;
use Gamecon\Logger\Zaznamnik;
use Gamecon\Pravo;
use Gamecon\Role\Role;
use Gamecon\Shop\TypPredmetu;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\Exceptions\HromadneOdhlasovaniJePrilisBrzyPoVlne;
use Gamecon\Uzivatel\Exceptions\NaHromadneOdhlasovaniJeBrzy;
use Gamecon\Uzivatel\Exceptions\NaHromadneOdhlasovaniJePozde;
use Gamecon\Uzivatel\Exceptions\VlnaAktivitUzBylaOtevrena;
use Gamecon\Uzivatel\HromadneOdhlaseniNeplaticu;
use Gamecon\Uzivatel\KategorieNeplatice;
use Granam\RemoveDiacritics\RemoveDiacritics;

use function PHPUnit\Framework\assertCount;

class HromadneOdhlaseniNeplaticuTest extends AbstractTestDb
{
    private const int ID_NAHODNEHO_PREDMETU = 100;
    private const int ID_PREDMETU_UBYTOVANI = 101;
    private const int ID_LARP_AKTIVITY = 1000;
    private const int ID_RPG_AKTIVITY = 1010;
    private const int ID_JINE_AKTIVITY = 1020;

    private const int VELKY_DLUH_NIC_NEDAM = 200;
    private const int VELKY_DLUH_DAM_MALO = 201;
    private const int VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI = 202;
    private const int VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY = 203;
    private const int VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT = 2010;
    private const int VELKY_DLUH_DAM_MALO_NEODHLASOVAT = 2220;
    private const int VELKY_DLUH_NIC_NEDAM_LETOS_NEJSEM = 2230;
    private const int VELKY_DLUH_DAM_MALO_LETOS_NEJSEM = 2240;

    private const array LETOS_PRIHLASENI_UZIVATELE = [
        self::VELKY_DLUH_NIC_NEDAM,
        self::VELKY_DLUH_DAM_MALO,
        self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI,
        self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY,
        self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT,
        self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT,
    ];

    protected static bool $disableStrictTransTables = true;

    protected static function getSetUpBeforeClassInitQueries(): array
    {
        $systemoveNastaveni = SystemoveNastaveni::zGlobals();

        // Cleanup: remove any stale rows with our hardcoded IDs (committed by Foundry
        // or left over from a test isolation failure in a previous class)
        $allTestUserIds = implode(', ', [
            self::VELKY_DLUH_NIC_NEDAM,
            self::VELKY_DLUH_DAM_MALO,
            self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI,
            self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY,
            self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT,
            self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT,
            self::VELKY_DLUH_NIC_NEDAM_LETOS_NEJSEM,
            self::VELKY_DLUH_DAM_MALO_LETOS_NEJSEM,
        ]);
        $queries[] = "DELETE FROM uzivatele_hodnoty WHERE id_uzivatele IN ({$allTestUserIds})";

        $queries[] = self::nejakyPredmetQuery($systemoveNastaveni);
        $queries[] = self::predmetUbytovaniQuery($systemoveNastaveni);
        $queries[] = self::aktivitaLarpQuery($systemoveNastaveni, $cenaLarpu = 11.1);
        $queries[] = self::aktivitaRpgQuery($systemoveNastaveni, $cenaRpg = 22.2);
        $queries[] = self::aktivitaJinaAktvitaQuery($systemoveNastaveni, $cenaJineAkivity = 33.3);

        // očekávaná kategorie neplatiče 1 LETOS_NEPOSLAL_NIC_A_LONI_NIC_NEBO_MA_VELKY_DLUH
        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_NIC_NEDAM, 'Velký dluh', 'Nic nedám');
        $queries[] = self::prihlasenNaLetosniGcVcasQuery(self::VELKY_DLUH_NIC_NEDAM);
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_NIC_NEDAM, $systemoveNastaveni);

        // očekávaná kategorie neplatiče 2 LETOS_POSLAL_MALO_A_MA_VELKY_DLUH
        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_DAM_MALO, 'Velký dluh', 'Dám málo');
        $queries[] = self::prihlasenNaLetosniGcVcasQuery(self::VELKY_DLUH_DAM_MALO);
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_DAM_MALO, $systemoveNastaveni);
        $queries[] = self::poslalMaloQuery(self::VELKY_DLUH_DAM_MALO, $systemoveNastaveni);

        // očekávaná kategorie neplatiče 2 LETOS_POSLAL_MALO_A_MA_VELKY_DLUH postupné odhlašování
        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI, 'Velký dluh', 'Dám málo, Odhlašte ubytování');
        $queries[] = self::prihlasenNaLetosniGcVcasQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI);
        $queries[] = self::poslalMaloQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI, $systemoveNastaveni);
        $queries[] = self::nakupUbytovaniQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI, $systemoveNastaveni, 1.0);
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI, $systemoveNastaveni, -0.1 /* zrušením ubytování už tohle nebude velký dluh */);

        // očekávaná kategorie neplatiče 2 LETOS_POSLAL_MALO_A_MA_VELKY_DLUH postupné odhlašování
        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY, 'Velký dluh', 'Dám málo, Odhlašte aktivity');
        $queries[] = self::prihlasenNaLetosniGcVcasQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY);
        $queries[] = self::poslalMaloQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY, $systemoveNastaveni);
        $queries[] = self::prihlaseniNaLarpQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY);
        $queries[] = self::prihlaseniNaRpgQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY);
        $queries[] = self::prihlaseniNaJinouAktivituQuery(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY);
        $queries[] = self::nakupProVelkyDluhQuery(
            self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY,
            $systemoveNastaveni,
            -$cenaLarpu - $cenaRpg - 0.1 /* zrušením některých aktivit už tohle nebude velký dluh */);

        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT, 'Velký dluh', 'Nic nedám, Neodhlašovat');
        $queries[] = self::prihlasenNaLetosniGcVcasQuery(self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT);
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT, $systemoveNastaveni);
        $queries[] = self::neodhlasovatQuery(self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT);

        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT, 'Velký dluh', 'Dám málo, Neodhlašovat');
        $queries[] = self::prihlasenNaLetosniGcVcasQuery(self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT);
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT, $systemoveNastaveni);
        $queries[] = self::poslalMaloQuery(self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT, $systemoveNastaveni);
        $queries[] = self::neodhlasovatQuery(self::VELKY_DLUH_DAM_MALO_NEODHLASOVAT);

        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_NIC_NEDAM_LETOS_NEJSEM, 'Velký dluh', 'Nic nedám, Letos nejsem');
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_NIC_NEDAM_LETOS_NEJSEM, $systemoveNastaveni);

        $queries[] = self::uzivatelQuery(self::VELKY_DLUH_DAM_MALO_LETOS_NEJSEM, 'Velký dluh', 'Dám málo, Letos nejsem');
        $queries[] = self::nakupProVelkyDluhQuery(self::VELKY_DLUH_DAM_MALO_LETOS_NEJSEM, $systemoveNastaveni);
        $queries[] = self::poslalMaloQuery(self::VELKY_DLUH_DAM_MALO_LETOS_NEJSEM, $systemoveNastaveni);

        return $queries;
    }

    private static function predmetUbytovaniQuery(SystemoveNastaveni $systemoveNastaveni): string
    {
        return self::predmetQuery(
            self::ID_PREDMETU_UBYTOVANI,
            TypPredmetu::UBYTOVANI,
            'luxusní 0+KK',
            $systemoveNastaveni,
        );
    }

    private static function nejakyPredmetQuery(SystemoveNastaveni $systemoveNastaveni): string
    {
        return self::predmetQuery(
            self::ID_NAHODNEHO_PREDMETU,
            // pozor dvoje vstupné logika ignoruje, jako "koupený předmět" se použije jen jedno
            TypPredmetu::VSTUPNE,
            'cosi kdesi',
            $systemoveNastaveni,
        );
    }

    private static function predmetQuery(
        int $idPredmetu,
        int $typPredmetu,
        string $nazev,
        SystemoveNastaveni $systemoveNastaveni,
    ): string {
        $rok = $systemoveNastaveni->rocnik();
        $kodPredmetu = kodZNazvu($nazev . '_' . $rok);

        return <<<SQL
INSERT INTO shop_predmety
SET id_predmetu = {$idPredmetu},
    nazev = '{$nazev}',
    model_rok = {$rok},
    kod_predmetu = '{$kodPredmetu}',
    typ = {$typPredmetu},
    cena_aktualni = 0.0 -- nemá na nic vliv, "nákup" řešíme přímým zápisem do DB včetně vlastní podejní ceny
SQL;
    }

    private static function aktivitaLarpQuery(SystemoveNastaveni $systemoveNastaveni, float $cena): string
    {
        return self::aktivitaQuery(
            self::ID_LARP_AKTIVITY,
            TypAktivity::LARP,
            'Na dudlíky',
            $cena,
            $systemoveNastaveni,
        );
    }

    private static function aktivitaRpgQuery(SystemoveNastaveni $systemoveNastaveni, float $cena): string
    {
        return self::aktivitaQuery(
            self::ID_RPG_AKTIVITY,
            TypAktivity::RPG,
            'Dračí poupě',
            $cena,
            $systemoveNastaveni,
        );
    }

    private static function aktivitaJinaAktvitaQuery(SystemoveNastaveni $systemoveNastaveni, float $cena): string
    {
        return self::aktivitaQuery(
            self::ID_JINE_AKTIVITY,
            TypAktivity::EPIC,
            'Organizace Gameconu',
            $cena,
            $systemoveNastaveni,
        );
    }

    private static function aktivitaQuery(
        int $idAktivity,
        int $typAktivity,
        string $nazev,
        float $cena,
        SystemoveNastaveni $systemoveNastaveni,
    ): string {
        $rok = $systemoveNastaveni->rocnik();

        return <<<SQL
INSERT INTO akce_seznam
SET id_akce = {$idAktivity},
    typ = {$typAktivity},
    nazev_akce = '{$nazev}',
    rok = {$rok},
    cena = {$cena}
SQL;
    }

    private static function uzivatelQuery(int $idUzivatele, string $jmeno, string $prijmeni): string
    {
        $login = RemoveDiacritics::toSnakeCaseId("{$jmeno} {$prijmeni}");
        $email = str_replace('_', '.', $login) . '@dot.com';

        return <<<SQL
INSERT INTO uzivatele_hodnoty SET id_uzivatele = {$idUzivatele}, login_uzivatele = '{$login}', jmeno_uzivatele = '{$jmeno}', prijmeni_uzivatele = '{$prijmeni}', email1_uzivatele = '{$email}'
SQL;
    }

    private static function prihlasenNaLetosniGcVcasQuery(int $idUzivatele): string
    {
        $rolePrihlasenNaLetosniGc = Role::PRIHLASEN_NA_LETOSNI_GC;
        $uzivatelSystem = \Uzivatel::SYSTEM;
        $posazen = (new \DateTimeImmutable('-2 weeks'))->format(DateTimeCz::FORMAT_DB);

        return <<<SQL
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil, posazen)
VALUES ({$idUzivatele}, {$rolePrihlasenNaLetosniGc}, {$uzivatelSystem}, '{$posazen}')
SQL;
    }

    private static function nakupProVelkyDluhQuery(
        int $idUzivatele,
        SystemoveNastaveni $systemoveNastaveni,
        float $upravaCeny = 0.0,
    ): string {
        $rok = $systemoveNastaveni->rocnik();
        $velkyDluh = $systemoveNastaveni->neplaticCastkaVelkyDluh();
        $poslalMalo = self::poslalMalo($systemoveNastaveni);
        $cena = $velkyDluh + $poslalMalo + $upravaCeny;
        $idPredmetuSCenouVelkehoDluhu = self::ID_NAHODNEHO_PREDMETU;

        return self::nakupQuery($idUzivatele, $idPredmetuSCenouVelkehoDluhu, $rok, $cena);
    }

    private static function nakupUbytovaniQuery(
        int $idUzivatele,
        SystemoveNastaveni $systemoveNastaveni,
        float $cena,
    ): string {
        $rok = $systemoveNastaveni->rocnik();
        $idPredmetuUbytovani = self::ID_PREDMETU_UBYTOVANI;

        return self::nakupQuery($idUzivatele, $idPredmetuUbytovani, $rok, $cena);
    }

    private static function nakupQuery(
        int $idUzivatele,
        int $idPredmetuUbytovani,
        int $rok,
        float $cena,
    ): string {
        return <<<SQL
INSERT INTO shop_nakupy(id_uzivatele, id_predmetu, rok, cena_nakupni)
VALUES ({$idUzivatele}, {$idPredmetuUbytovani}, {$rok}, {$cena})
SQL;
    }

    private static function prihlaseniNaLarpQuery(int $idUzivatele): string
    {
        return self::prihlaseniNaAktivitu(self::ID_LARP_AKTIVITY, $idUzivatele);
    }

    private static function prihlaseniNaRpgQuery(int $idUzivatele): string
    {
        return self::prihlaseniNaAktivitu(self::ID_RPG_AKTIVITY, $idUzivatele);
    }

    private static function prihlaseniNaJinouAktivituQuery(int $idUzivatele): string
    {
        return self::prihlaseniNaAktivitu(self::ID_JINE_AKTIVITY, $idUzivatele);
    }

    private static function prihlaseniNaAktivitu(int $idAktivity, int $idUzivatele): string
    {
        $stavPrihlaseni = StavPrihlaseni::PRIHLASEN;

        return <<<SQL
INSERT INTO akce_prihlaseni
    SET id_akce = {$idAktivity}, id_uzivatele = {$idUzivatele}, id_stavu_prihlaseni = {$stavPrihlaseni}
SQL;
    }

    private static function poslalMaloQuery(int $idUzivatele, SystemoveNastaveni $systemoveNastaveni): string
    {
        $rok = $systemoveNastaveni->rocnik();
        $poslalMalo = self::poslalMalo($systemoveNastaveni);
        $uzivatelSystem = \Uzivatel::SYSTEM;

        return <<<SQL
INSERT INTO platby SET id_uzivatele = {$idUzivatele}, rok = {$rok}, castka = {$poslalMalo}, provedl = {$uzivatelSystem}
SQL;
    }

    private static function poslalMalo(SystemoveNastaveni $systemoveNastaveni): float
    {
        return (float) $systemoveNastaveni->neplaticCastkaPoslalDost() - 0.01;
    }

    private static function neodhlasovatQuery(int $idUzivatele): string
    {
        $roleNeodhlasovat = Role::LETOSNI_NEODHLASOVAT;
        $uzivatelSystem = \Uzivatel::SYSTEM;

        return <<<SQL
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil)
VALUES ({$idUzivatele}, {$roleNeodhlasovat}, {$uzivatelSystem})
SQL;
    }

    /**
     * @test
     */
    public function muzuZalogovatNotifikovaniNeplaticuOBrzkemHromadnemOdhlaseniAZpetnePrecistKdy()
    {
        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(SystemoveNastaveni::zGlobals());

        $hromadneOdhlasovaniKdy = new \DateTimeImmutable('2023-05-01 01:01:01');
        $staloSeKdy = new \DateTimeImmutable('2023-05-01 10:11:12');
        $poradiOznameni = 1;
        $hromadneOdhlaseniNeplaticu->zalogujNotifikovaniNeplaticuOBrzkemHromadnemOdhlaseni(
            123,
            $hromadneOdhlasovaniKdy,
            $poradiOznameni,
            \Uzivatel::zIdUrcite(1),
            $staloSeKdy,
        );
        $kdyZLogu = $hromadneOdhlaseniNeplaticu->neplaticiNotifikovaniOBrzkemHromadnemOdhlaseniKdy(
            $hromadneOdhlasovaniKdy,
            $poradiOznameni,
        );
        self::assertEquals($staloSeKdy, $kdyZLogu);
    }

    /**
     * @test
     */
    public function muzuZalogovatNotifikovaniCfoOBrzkemHromadnemOdhlaseniAZpetnePrecistKdy()
    {
        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(SystemoveNastaveni::zGlobals());

        $hromadneOdhlasovaniKdy = new \DateTimeImmutable('2023-06-02 02:02:02');
        $staloSeKdy = new \DateTimeImmutable('2023-06-02 03:04:05');
        $poradiOznameni = 1;
        $hromadneOdhlaseniNeplaticu->zalogujNotifikovaniCfoOBrzkemHromadnemOdhlaseni(
            123,
            $hromadneOdhlasovaniKdy,
            $poradiOznameni,
            \Uzivatel::zIdUrcite(1),
            $staloSeKdy,
        );
        $kdyZLogu = $hromadneOdhlaseniNeplaticu->cfoNotifikovanOBrzkemHromadnemOdhlaseniKdy(
            $hromadneOdhlasovaniKdy,
            $poradiOznameni,
        );
        self::assertEquals($staloSeKdy, $kdyZLogu);
    }

    /**
     * @test
     */
    public function nemuzuZiskatNeplaticeKdyzNejblizsiOdhlasovaniTeprveBude()
    {
        $systemoveNastaveni = SystemoveNastaveni::zGlobals();
        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(SystemoveNastaveni::zGlobals());
        $nejblizsiHromadneOdhlasovaniVBudoucnu = $systemoveNastaveni->ted()->modify('+1 second');

        self::expectException(NaHromadneOdhlasovaniJeBrzy::class);
        $generator = $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($nejblizsiHromadneOdhlasovaniVBudoucnu);
        $generator->next();
    }

    /**
     * @test
     */
    public function nemuzuZiskatNeplaticeKdyzOknoProNejblizsiOdhlasovaniUzBylo()
    {
        $systemoveNastaveni = SystemoveNastaveni::zGlobals();
        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(SystemoveNastaveni::zGlobals());
        $nejblizsiHromadneOdhlasovaniVcera = $systemoveNastaveni->ted()->modify('-1 day -1 second');

        self::expectException(NaHromadneOdhlasovaniJePozde::class);
        $generator = $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($nejblizsiHromadneOdhlasovaniVcera);
        $generator->next();
    }

    /**
     * Toto by se nemělo nidky stát. Ale známe ta "nikdy"...
     *
     * @test
     */
    public function nemuzuZiskatNeplaticeKdyzCasProOdhlasovaniJeZarovenSVlnouAktivit()
    {
        $nejblizsiHromadneOdhlasovaniKdy = new \DateTimeImmutable();
        $nejblizsiVlnaOdhlaseni = DateTimeGamecon::createFromInterface($nejblizsiHromadneOdhlasovaniKdy);
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou($nejblizsiVlnaOdhlaseni);

        self::assertEquals(
            $nejblizsiHromadneOdhlasovaniKdy,
            $systemoveNastaveni->nejblizsiVlnaKdy(),
            'Pro tento negativní test potřebujeme datum odhlašování stejné jako nejbližší vlnu aktivit',
        );

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu($systemoveNastaveni);

        self::expectException(HromadneOdhlasovaniJePrilisBrzyPoVlne::class);

        $generator = $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($nejblizsiHromadneOdhlasovaniKdy);
        $generator->next();
    }

    private function dejSystemoveNastaveniSNejblizsiVlnou(
        DateTimeGamecon $nejblizsiVlnaKdy,
        ?DateTimeImmutableStrict $prvniHromadneOdhlasovani = null,
        ?DateTimeImmutableStrict $ted = null,
    ): SystemoveNastaveni {
        $puvodni = SystemoveNastaveni::zGlobals();

        return new class($puvodni, $nejblizsiVlnaKdy, $prvniHromadneOdhlasovani, $ted) extends SystemoveNastaveni {
            public function __construct(
                SystemoveNastaveni $puvodni,
                private readonly DateTimeGamecon $nejblizsiVlnaKdy,
                private readonly ?DateTimeImmutableStrict $nejblizsiHromadneOdhlasovaniKdy,
                private readonly ?DateTimeImmutableStrict $pevneTed,
            ) {
                parent::__construct(
                    rocnik: $puvodni->rocnik(),
                    ted: $puvodni->ted(),
                    prostredi: $puvodni->prostredi(),
                    databazoveNastaveni: $puvodni->databazoveNastaveni(),
                    rootAdresarProjektu: $puvodni->rootAdresarProjektu(),
                    privateCacheDir: $puvodni->privateCacheDir(),
                    kernel: $puvodni->kernel(),
                    publicCacheDir: $puvodni->publicCacheDir(),
                );
            }

            public function nejblizsiVlnaKdy(?\DateTimeInterface $platnostZpetneKDatu = null, bool $overovatDatumZpetne = true): DateTimeGamecon
            {
                return $this->nejblizsiVlnaKdy;
            }

            public function ted(): DateTimeImmutableStrict
            {
                return $this->pevneTed ?? new DateTimeImmutableStrict();
            }

            public function rocnik(): int
            {
                return ROCNIK;
            }

            public function prvniHromadneOdhlasovani(): DateTimeImmutableStrict
            {
                return $this->nejblizsiHromadneOdhlasovaniKdy ?? parent::prvniHromadneOdhlasovani();
            }
        };
    }

    /**
     * Toto by se nemělo nidky stát. Ale známe ta "nikdy"...
     *
     * @test
     */
    public function nemuzuZiskatNeplaticeKdyzCasProOdhlasovaniJeAzPoVlneAktivit()
    {
        $nejblizsiHromadneOdhlasovaniKdy = new \DateTimeImmutable();
        $nejblizsiVlnaOdhlasovani = DateTimeGamecon::createFromInterface($nejblizsiHromadneOdhlasovaniKdy)
            ->modify('-1 second');
        $ted = new DateTimeImmutableStrict();
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou($nejblizsiVlnaOdhlasovani);
        $platnostZpetneKDatu = $ted->modify('-1 day');

        self::assertGreaterThan(
            $systemoveNastaveni->nejblizsiVlnaKdy($platnostZpetneKDatu),
            $nejblizsiHromadneOdhlasovaniKdy,
            'Pro tento negativní test potřebujeme datum odhlašování až po nejbližší vlně aktivit',
        );

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu($systemoveNastaveni);

        self::expectException(HromadneOdhlasovaniJePrilisBrzyPoVlne::class);
        $generator = $hromadneOdhlaseniNeplaticu->neplaticiAKategorie(
            $nejblizsiHromadneOdhlasovaniKdy,
            $platnostZpetneKDatu,
            $ted,
        );
        $generator->next();
    }

    /**
     * Trello 1464, skutečný průběh podle logu hromadných akcí: odhlašování bylo naplánované na 20:16 (deset minut před
     * třetí vlnou ve 20:26), vlnu ve 20:28:47 otevřel org ručně (47 aktivit) a cron pustil odhlášení až ve 21:16:23.
     * Odhlásil i přihlášky udělané právě ve vlně. Automatická aktivace hned po něm už neměla co aktivovat.
     *
     * @test
     */
    public function prvniOdhlasovaniNeprobehnePoRucnimOtevreniVlnyJakoPriIncidentu()
    {
        $odhlasovaniKdy = $this->casIncidentu('20:16');
        $vlnaKdy = DateTimeGamecon::createFromInterface($this->casIncidentu('20:26'));
        $rucniAktivaceKdy = $this->casIncidentu('20:28:47');
        $behKdy = $this->casIncidentu('21:16:23');
        // ruční aktivace se přes HromadneAkceAktivit zaloguje se skutečným časem, pro čas incidentu ji zapíšeme přímo
        dbQuery(<<<'SQL'
INSERT INTO hromadne_akce_log(skupina, akce, vysledek, provedl, kdy)
VALUES ('aktivity', 'rucni-aktivace', '47', 1, $0)
SQL, [
            0 => $rucniAktivaceKdy->format(DateTimeCz::FORMAT_DB),
        ]);

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(
            $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $behKdy),
        );

        try {
            $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($odhlasovaniKdy, null, $behKdy)->current();
            self::fail('Odhlašování po ručním otevření vlny mělo skončit výjimkou ' . VlnaAktivitUzBylaOtevrena::class);
        } catch (VlnaAktivitUzBylaOtevrena $vlnaAktivitUzBylaOtevrena) {
            $zprava = $vlnaAktivitUzBylaOtevrena->getMessage();
            self::assertStringContainsString($odhlasovaniKdy->format(DateTimeCz::FORMAT_DB), $zprava, 'Zpráva má říct čas naplánovaného odhlašování');
            self::assertStringContainsString($vlnaKdy->format(DateTimeCz::FORMAT_DB), $zprava, 'Zpráva má říct čas vlny');
            self::assertStringContainsString(
                "aktivovány ručně v '{$rucniAktivaceKdy->format(DateTimeCz::FORMAT_DB)}'",
                $zprava,
                'Zpráva má říct, kdy vlnu někdo ručně otevřel',
            );
            self::assertStringContainsString($behKdy->format(DateTimeCz::FORMAT_DB), $zprava, 'Zpráva má říct čas spuštění odhlašování');
        }
    }

    /**
     * @test
     */
    public function prvniOdhlasovaniNeprobehneKratcePoVlneKdyzUzBylaVlnaAktivovana()
    {
        $odhlasovaniKdy = $this->casIncidentu('20:16');
        $vlnaKdy = DateTimeGamecon::createFromInterface($this->casIncidentu('20:26'));
        $this->zalogujAutomatickouAktivaciVlny($vlnaKdy, $this->casIncidentu('20:27'));

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(
            $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $this->casIncidentu('20:31')),
        );

        $this->expectException(VlnaAktivitUzBylaOtevrena::class);
        $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($odhlasovaniKdy, null, $this->casIncidentu('20:31'))->current();
    }

    /**
     * Pojistka pro vlnu otevřenou jinak než cronem nebo pro chybějící záznam o aktivaci.
     *
     * @test
     */
    public function prvniOdhlasovaniNeprobehneViceNezHodinuPoVlneIBezZaznamuOAktivaci()
    {
        $odhlasovaniKdy = $this->casIncidentu('20:16');
        $vlnaKdy = DateTimeGamecon::createFromInterface($this->casIncidentu('20:26'));
        $behKdy = $this->casIncidentu('20:26')->modify(
            '+' . HromadneOdhlaseniNeplaticu::NEJPOZDEJI_PO_NAPLANOVANE_VLNE_MINUT . ' minutes +1 second',
        );

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(
            $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $behKdy),
        );

        $this->expectException(VlnaAktivitUzBylaOtevrena::class);
        $this->expectExceptionMessage('aktivace vlny v logu není');
        $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($odhlasovaniKdy, null, $behKdy)->current();
    }

    /**
     * Zpožděný hodinový cron pustí v jednom požadavku odhlášení a po něm aktivaci vlny. Takové odhlášení nic nepokazí
     * a nesmí se přeskočit.
     *
     * @test
     *
     * @dataProvider provideBehyPredOtevrenimVlny
     */
    public function prvniOdhlasovaniProbehneDokudVlnaNeniAktivovana(string $behKdy)
    {
        $odhlasovaniKdy = $this->casIncidentu('20:16');
        $vlnaKdy = DateTimeGamecon::createFromInterface($this->casIncidentu('20:26'));
        $behKdy = $this->casIncidentu($behKdy);
        // aktivace jiné vlny (třeba té druhé) pojistku spustit nesmí
        $this->zalogujAutomatickouAktivaciVlny(
            DateTimeGamecon::createFromInterface($this->casIncidentu('20:26')->modify('-2 weeks')),
            $this->casIncidentu('20:26')->modify('-2 weeks'),
        );

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(
            $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $behKdy),
        );

        $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($odhlasovaniKdy, null, $behKdy)->current();
        $this->addToAssertionCount(1); // výjimka by test shodila
    }

    public static function provideBehyPredOtevrenimVlny(): array
    {
        return [
            'v naplánovaný čas, před vlnou'                    => ['20:16'],
            'před vlnou'                                       => ['20:20'],
            '5 minut po vlně, aktivace ještě neproběhla'       => ['20:31'],
            '21:14, aktivace ještě neproběhla'                 => ['21:14'],
            'přesně hodinu po vlně, aktivace ještě neproběhla' => ['21:26'],
        ];
    }

    /**
     * Varovné e-maily volají neplaticiAKategorie() s časem posunutým do budoucna (teď + posun). Když se jeden běh cronu
     * vynechá, simulovaný čas přeskočí vlnu + 60 minut, ale skutečný čas je pořád dny před vlnou: varování musí odejít.
     *
     * @test
     */
    public function varovaniSPosunutymCasemProjdeIPoVynechanemBehuCronu()
    {
        $odhlasovaniKdy = $this->casIncidentu('20:16');
        $vlnaKdy = DateTimeGamecon::createFromInterface($this->casIncidentu('20:26'));
        $posun = '+3 day';
        // běh ve 21:14 tři dny předem se vynechal, další je ve 22:14
        $ted = $this->casIncidentu('22:14')->modify('-3 days');
        $simulovanyBehKdy = $ted->modify($posun);
        self::assertGreaterThan(
            (clone $vlnaKdy)->modify('+' . HromadneOdhlaseniNeplaticu::NEJPOZDEJI_PO_NAPLANOVANE_VLNE_MINUT . ' minutes'),
            $simulovanyBehKdy,
            'Pro tento test potřebujeme simulovaný čas běhu až za časovou zálohou pojistky',
        );

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(
            $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $ted),
        );

        $hromadneOdhlaseniNeplaticu->neplaticiAKategorie($odhlasovaniKdy, null, $simulovanyBehKdy)->current();
        $this->addToAssertionCount(1); // výjimka by test shodila
    }

    /**
     * Cron nepoběží, vlnu otevře org ručně tlačítkem v modulu Aktivity a cron se pak vzpamatuje.
     *
     * @test
     */
    public function prvniOdhlasovaniNeprobehnePoRucniAktivaciVlny()
    {
        // ruční aktivace se loguje se skutečným časem, proto vlna kolem skutečného teď
        $ted = new DateTimeImmutableStrict();
        $vlnaKdy = DateTimeGamecon::createFromInterface($ted->modify('-5 minutes'));
        $odhlasovaniKdy = DateTimeImmutableStrict::createFromInterface($vlnaKdy)->modify('-10 minutes');
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $ted);
        $this->pripravAktivituKAktivaci();
        $aktivovano = (new HromadneAkceAktivit($systemoveNastaveni))->hromadneAktivovatRucne(\Uzivatel::zIdUrcite(1));
        self::assertGreaterThan(0, $aktivovano, 'Ruční aktivace měla něco aktivovat');

        $this->expectException(VlnaAktivitUzBylaOtevrena::class);
        $this->expectExceptionMessage('aktivovány ručně');
        (new HromadneOdhlaseniNeplaticu($systemoveNastaveni))->neplaticiAKategorie($odhlasovaniKdy, null, $ted)->current();
    }

    /**
     * Ruční hromadná aktivace dávno před vlnou (třeba kvůli předchozí vlně) tuhle vlnu neotevřela.
     *
     * @test
     */
    public function staraRucniAktivaceOdhlasovaniNezablokuje()
    {
        // ruční aktivace se zaloguje teď, vlna a odhlašování jsou víc než den po ní
        $vlnaKdy = DateTimeGamecon::createFromInterface((new DateTimeImmutableStrict())->modify('+1 day +1 hour'));
        $odhlasovaniKdy = DateTimeImmutableStrict::createFromInterface($vlnaKdy)->modify('-10 minutes');
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $odhlasovaniKdy);
        $this->pripravAktivituKAktivaci();
        $aktivovano = (new HromadneAkceAktivit($systemoveNastaveni))->hromadneAktivovatRucne(\Uzivatel::zIdUrcite(1));
        self::assertGreaterThan(0, $aktivovano, 'Ruční aktivace měla něco aktivovat');

        (new HromadneOdhlaseniNeplaticu($systemoveNastaveni))->neplaticiAKategorie($odhlasovaniKdy, null, $odhlasovaniKdy)->current();
        $this->addToAssertionCount(1); // výjimka by test shodila
    }

    /**
     * Kliknutí na „aktivovat vše“, když nic připravené není, žádnou vlnu neotevřelo.
     *
     * @test
     */
    public function rucniAktivaceBezAktivovanychAktivitOdhlasovaniNezablokuje()
    {
        $ted = new DateTimeImmutableStrict();
        $vlnaKdy = DateTimeGamecon::createFromInterface($ted->modify('-5 minutes'));
        $odhlasovaniKdy = DateTimeImmutableStrict::createFromInterface($vlnaKdy)->modify('-10 minutes');
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $ted);
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET stav = $0 WHERE stav = $1 AND rok = $2
SQL, [
            0 => StavAktivity::NOVA,
            1 => StavAktivity::PRIPRAVENA,
            2 => $systemoveNastaveni->rocnik(),
        ]);
        $aktivovano = (new HromadneAkceAktivit($systemoveNastaveni))->hromadneAktivovatRucne(\Uzivatel::zIdUrcite(1));
        self::assertSame(0, $aktivovano, 'Pro tento test nesmí ruční aktivace nic aktivovat');

        (new HromadneOdhlaseniNeplaticu($systemoveNastaveni))->neplaticiAKategorie($odhlasovaniKdy, null, $ted)->current();
        $this->addToAssertionCount(1); // výjimka by test shodila
    }

    /**
     * @test
     */
    public function hromadneOdhlaseniPoAktivaciVlnyNikohoNeodhlasi()
    {
        $odhlasovaniKdy = $this->casIncidentu('20:16');
        $vlnaKdy = DateTimeGamecon::createFromInterface($this->casIncidentu('20:26'));
        $this->zalogujAutomatickouAktivaciVlny($vlnaKdy, $this->casIncidentu('20:29'));
        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(
            $this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, $odhlasovaniKdy, $this->casIncidentu('21:14')),
        );

        try {
            $hromadneOdhlaseniNeplaticu->hromadneOdhlasit(
                zdrojOdhlaseniZaklad: 'test',
                zaznamnik: null,
                nejblizsiHromadneOdhlasovaniKdy: $odhlasovaniKdy,
            );
            self::fail('Odhlášení po otevření vlny mělo skončit výjimkou ' . VlnaAktivitUzBylaOtevrena::class);
        } catch (VlnaAktivitUzBylaOtevrena) {
            self::assertSame(0, $hromadneOdhlaseniNeplaticu->odhlasenoCelkem());
            self::assertNull(
                $hromadneOdhlaseniNeplaticu->odhlaseniProvedenoKdy($odhlasovaniKdy),
                'Přeskočené odhlášení se nesmí zapsat jako provedené',
            );
        }
    }

    /**
     * @test
     */
    public function muzuZalogovatNotifikovaniCfoOPreskoceniHromadnehoOdhlaseniAZpetnePrecistKdy()
    {
        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu(SystemoveNastaveni::zGlobals());
        $hromadneOdhlasovaniKdy = new \DateTimeImmutable('2023-06-02 02:02:02');
        $staloSeKdy = new \DateTimeImmutable('2023-06-02 03:04:05');

        self::assertNull(
            $hromadneOdhlaseniNeplaticu->cfoNotifikovanOPreskoceniHromadnehoOdhlaseniKdy($hromadneOdhlasovaniKdy),
            'Před odesláním e-mailu nemá být v logu nic, jinak by e-mail nikdy neodešel',
        );

        $hromadneOdhlaseniNeplaticu->zalogujNotifikovaniCfoOPreskoceniHromadnehoOdhlaseni(
            $hromadneOdhlasovaniKdy,
            \Uzivatel::zIdUrcite(1),
            $staloSeKdy,
        );

        self::assertEquals(
            $staloSeKdy,
            $hromadneOdhlaseniNeplaticu->cfoNotifikovanOPreskoceniHromadnehoOdhlaseniKdy($hromadneOdhlasovaniKdy),
        );
        self::assertNull(
            $hromadneOdhlaseniNeplaticu->cfoNotifikovanOPreskoceniHromadnehoOdhlaseniKdy($hromadneOdhlasovaniKdy->modify('+1 week')),
            'Záznam o e-mailu platí jen pro jedno odhlašování',
        );
    }

    private function casIncidentu(string $casVeDni): DateTimeImmutableStrict
    {
        return new DateTimeImmutableStrict(ROCNIK . "-07-01 {$casVeDni}"); // "20:16" i "20:28:47"
    }

    private function pripravAktivituKAktivaci(): void
    {
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET stav = $0 WHERE id_akce = $1
SQL, [
            0 => StavAktivity::PRIPRAVENA,
            1 => self::ID_JINE_AKTIVITY,
        ]);
    }

    private function zalogujAutomatickouAktivaciVlny(DateTimeGamecon $vlnaKdy, DateTimeImmutableStrict $ted): void
    {
        (new HromadneAkceAktivit($this->dejSystemoveNastaveniSNejblizsiVlnou($vlnaKdy, null, $ted)))
            ->hromadneAktivovatAutomaticky();
        self::assertNotNull(
            (new HromadneAkceAktivit(SystemoveNastaveni::zGlobals()))->automatickaAktivaceProvedenaKdy($vlnaKdy),
            'Aktivace vlny se měla zapsat do logu hromadných akcí',
        );
    }

    /**
     * @test
     */
    public function hromadneOdhlaseniOdhlasiSpravneUzivateleNeboObjednavky()
    {
        $nejblizsiHromadneOdhlasovaniKdy = new DateTimeImmutableStrict();
        $nejblizsiVlnaOdhlasovani = DateTimeGamecon::createFromInterface($nejblizsiHromadneOdhlasovaniKdy)
            ->modify('+1 day');
        $ted = new DateTimeImmutableStrict();
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou(
            $nejblizsiVlnaOdhlasovani,
            $nejblizsiHromadneOdhlasovaniKdy,
        );
        $platnostZpetneKDatu ??= $ted->modify('-1 day');

        self::assertLessThan(
            $systemoveNastaveni->nejblizsiVlnaKdy($platnostZpetneKDatu),
            $nejblizsiHromadneOdhlasovaniKdy,
            'Pro tento test potřebujeme datum odhlašování před nejbližší vlnou aktivit',
        );

        $hromadneOdhlaseniNeplaticu = new HromadneOdhlaseniNeplaticu($systemoveNastaveni);
        $neplaticiAKategoriePredOdhlasenim = $this->serazeniNeplaticiAKategorie(
            $nejblizsiHromadneOdhlasovaniKdy,
            $ted,
            $platnostZpetneKDatu,
            $hromadneOdhlaseniNeplaticu,
        );

        $ocekavaniNeplaticiPredOdhlasenim = [
            [
                'neplatic'            => self::VELKY_DLUH_NIC_NEDAM,
                'kategorie_neplatice' => KategorieNeplatice::LETOS_NEPOSLAL_NIC_A_LONI_NIC_NEBO_MA_VELKY_DLUH,
            ],
            [
                'neplatic'            => self::VELKY_DLUH_DAM_MALO,
                'kategorie_neplatice' => KategorieNeplatice::LETOS_POSLAL_MALO_A_MA_VELKY_DLUH,
            ],
            [
                'neplatic'            => self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI,
                'kategorie_neplatice' => KategorieNeplatice::LETOS_POSLAL_MALO_A_MA_VELKY_DLUH,
            ],
            [
                'neplatic'            => self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY,
                'kategorie_neplatice' => KategorieNeplatice::LETOS_POSLAL_MALO_A_MA_VELKY_DLUH,
            ],
        ];
        $testovaciNicNedamNeodhlasovat = \Uzivatel::zIdUrcite(self::VELKY_DLUH_NIC_NEDAM_NEODHLASOVAT);
        self::assertTrue($testovaciNicNedamNeodhlasovat->maRoli(Role::LETOSNI_NEODHLASOVAT), 'Uživatel Nic Neodhlašovat by měl mít roli Neodhlašovat');
        self::assertTrue($testovaciNicNedamNeodhlasovat->maPravo(Pravo::NERUSIT_AUTOMATICKY_OBJEDNAVKY), 'Uživatel Nic Neodhlašovat by měl mít právo Nerušit Objednávky');
        self::assertSame($ocekavaniNeplaticiPredOdhlasenim, $neplaticiAKategoriePredOdhlasenim);

        foreach (self::LETOS_PRIHLASENI_UZIVATELE as $idUzivatele) {
            $testovaciUzivatelPoOdhlaseni = \Uzivatel::zIdUrcite($idUzivatele);
            self::assertTrue(
                $testovaciUzivatelPoOdhlaseni->gcPrihlasen(),
                "Uživatel '{$testovaciUzivatelPoOdhlaseni->celeJmeno()}' by měl být přihlášen",
            );
        }
        $velkyDluhDamMaloOdhlasteUbytovani = \Uzivatel::zIdUrcite(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI);
        $strukturovanyPrehled = $velkyDluhDamMaloOdhlasteUbytovani->finance()->dejStrukturovanyPrehled();
        self::assertCount(
            2,
            $strukturovanyPrehled,
            "Uživatel '{$velkyDluhDamMaloOdhlasteUbytovani->celeJmeno()}' by měl mít dvě objednávky",
        );

        $velkyDluhDamMaloOdhlasteAktivity = \Uzivatel::zIdUrcite(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY);
        $strukturovanyPrehled = $velkyDluhDamMaloOdhlasteAktivity->finance()->dejStrukturovanyPrehled();
        self::assertCount(
            1,
            $strukturovanyPrehled,
            "Uživatel '{$velkyDluhDamMaloOdhlasteAktivity->celeJmeno()}' by měl mít před odhlášením objednaný jeden předmět",
        );
        $idPrihlasenychAktivit = $this->idckaPrihlasenychAktivit($velkyDluhDamMaloOdhlasteAktivity);
        self::assertSame(
            [self::ID_LARP_AKTIVITY, self::ID_RPG_AKTIVITY, self::ID_JINE_AKTIVITY],
            $idPrihlasenychAktivit,
            "Uživatel '{$velkyDluhDamMaloOdhlasteAktivity->celeJmeno()}' by měl mít před odhlášením přihlášené jiné aktivity",
        );

        $zdrojOdhlaseniZaklad = basename(__CLASS__, '.php');
        $zdrojOdhlaseni = $zdrojOdhlaseniZaklad . '-1';

        $zruseneAktivityUzivatele = Aktivita::dejZruseneAktivityUzivatele(
            $velkyDluhDamMaloOdhlasteAktivity,
            $zdrojOdhlaseni,
            $systemoveNastaveni->rocnik(),
        );
        assertCount(0, $zruseneAktivityUzivatele, 'Před odhlášením nečekáme žádné už odhlášené aktivity');

        $this->zajistiMailyDoSouboru();
        $zaznamnik = new Zaznamnik();
        $hromadneOdhlaseniNeplaticu->hromadneOdhlasit(
            $zdrojOdhlaseniZaklad,
            $zaznamnik,
            $platnostZpetneKDatu,
            $nejblizsiHromadneOdhlasovaniKdy,
        );

        $neplaticiAKategoriePoOdhlaseni = $this->serazeniNeplaticiAKategorie(
            $nejblizsiHromadneOdhlasovaniKdy,
            $ted,
            $platnostZpetneKDatu,
            $hromadneOdhlaseniNeplaticu,
        );
        self::assertSame([], $neplaticiAKategoriePoOdhlaseni, 'Po odhlášení by neměl zůstat žádný neplatič');

        $velkyDluhDamMaloOdhlasteUbytovani = \Uzivatel::zIdUrcite(self::VELKY_DLUH_DAM_MALO_ODHLASTE_UBYTOVANI);
        $strukturovanyPrehled = $velkyDluhDamMaloOdhlasteUbytovani->finance()->dejStrukturovanyPrehled();
        self::assertCount(
            1,
            $strukturovanyPrehled,
            "Uživatel '{$velkyDluhDamMaloOdhlasteUbytovani->celeJmeno()}' by měl mít po odhlášení jednu objednávku",
        );

        $velkyDluhDamMaloOdhlasteAktivity = \Uzivatel::zIdUrcite(self::VELKY_DLUH_DAM_MALO_ODHLASTE_AKTIVITY);
        $strukturovanyPrehled = $velkyDluhDamMaloOdhlasteAktivity->finance()->dejStrukturovanyPrehled();
        self::assertCount(
            1,
            $strukturovanyPrehled,
            "Uživatel '{$velkyDluhDamMaloOdhlasteAktivity->celeJmeno()}' by měl mít po odhlášení jiný počet objednaných předmětů",
        );
        $idPrihlasenychAktivit = $this->idckaPrihlasenychAktivit($velkyDluhDamMaloOdhlasteAktivity);
        self::assertSame(
            [self::ID_JINE_AKTIVITY],
            $idPrihlasenychAktivit,
            "Uživatel '{$velkyDluhDamMaloOdhlasteAktivity->celeJmeno()}' by měl mít po odhlášení přihlášené jiné aktivity",
        );

        foreach (self::LETOS_PRIHLASENI_UZIVATELE as $idUzivatele) {
            $testovaciUzivatelPoOdhlaseni = \Uzivatel::zIdUrcite($idUzivatele);
            if (in_array($idUzivatele, [self::VELKY_DLUH_NIC_NEDAM, self::VELKY_DLUH_DAM_MALO], true)) {
                self::assertFalse(
                    $testovaciUzivatelPoOdhlaseni->gcPrihlasen(),
                    "Uživatel '{$testovaciUzivatelPoOdhlaseni->celeJmeno()}' by měl být odhlášen",
                );
            } else {
                self::assertTrue(
                    $testovaciUzivatelPoOdhlaseni->gcPrihlasen(),
                    "Uživatel '{$testovaciUzivatelPoOdhlaseni->celeJmeno()}' by měl zůstat přihlášen",
                );
            }
        }

        $idckaZaznamenanychOdhlasenych = array_map(static fn (\Uzivatel $uzivatel) => $uzivatel->id(), $zaznamnik->entity());
        sort($idckaZaznamenanychOdhlasenych);
        self::assertSame(
            [self::VELKY_DLUH_NIC_NEDAM, self::VELKY_DLUH_DAM_MALO],
            $idckaZaznamenanychOdhlasenych,
            'Očekáván jiný seznam zaznamenaných odhlášených uživatelů',
        );

        $zruseneAktivityUzivatele = Aktivita::dejZruseneAktivityUzivatele(
            $velkyDluhDamMaloOdhlasteAktivity,
            $zdrojOdhlaseni,
            $systemoveNastaveni->rocnik(),
        );
        assertCount(
            2,
            $zruseneAktivityUzivatele,
            "Po odhlášení Uživatele '{$testovaciUzivatelPoOdhlaseni->celeJmeno()}' čekáme jiný počet odhlášených aktivit",
        );
        $idckaZrusenychAktivitUzivatele = array_map(
            static fn (Aktivita $aktivita) => $aktivita->id(),
            $zruseneAktivityUzivatele,
        );
        sort($idckaZrusenychAktivitUzivatele);
        self::assertSame(
            [
                self::ID_LARP_AKTIVITY,
                self::ID_RPG_AKTIVITY,
            ],
            $idckaZrusenychAktivitUzivatele,
            "Očeáváme jiné odhlášené aktivity u uživatele '{$testovaciUzivatelPoOdhlaseni->celeJmeno()}'",
        );
    }

    /**
     * @test
     */
    public function casovyLimitPhpSePoHromadnemOdhlaseniVratiNaPuvodniHodnotu()
    {
        $nejblizsiHromadneOdhlasovaniKdy = new DateTimeImmutableStrict();
        $systemoveNastaveni = $this->dejSystemoveNastaveniSNejblizsiVlnou(
            DateTimeGamecon::createFromInterface($nejblizsiHromadneOdhlasovaniKdy)->modify('+1 day'),
            $nejblizsiHromadneOdhlasovaniKdy,
        );
        $this->zajistiMailyDoSouboru();

        $puvodniLimit = (int) ini_get('max_execution_time');
        set_time_limit(77);
        try {
            $pocetOdhlasenych = (new HromadneOdhlaseniNeplaticu($systemoveNastaveni))->hromadneOdhlasit(
                basename(__CLASS__, '.php'),
                new Zaznamnik(),
                $nejblizsiHromadneOdhlasovaniKdy->modify('-1 day'),
                $nejblizsiHromadneOdhlasovaniKdy,
            );

            self::assertGreaterThan(0, $pocetOdhlasenych, 'Test potřebuje aspoň jednoho odhlášeného neplatiče');
            self::assertSame(
                '77',
                ini_get('max_execution_time'),
                'Hromadné odhlášení si časový limit pro každého neplatiče prodlužuje, ale po sobě musí vrátit původní',
            );
        } finally {
            set_time_limit($puvodniLimit);
        }
    }

    /**
     * @test
     */
    public function casovyLimitPhpSePoOdhlaseniJednohoUcastnikaVratiNaPuvodniHodnotu()
    {
        $this->zajistiMailyDoSouboru();
        $ucastnik = \Uzivatel::zIdUrcite(self::VELKY_DLUH_NIC_NEDAM);
        self::assertTrue($ucastnik->gcPrihlasen(), 'Test potřebuje přihlášeného účastníka');

        $puvodniLimit = (int) ini_get('max_execution_time');
        set_time_limit(77);
        try {
            $odhlaseno = $ucastnik->odhlasZGc(basename(__CLASS__, '.php'), \Uzivatel::zId(\Uzivatel::SYSTEM));

            self::assertTrue($odhlaseno);
            self::assertSame(
                '77',
                ini_get('max_execution_time'),
                'Příprava a odeslání e-mailu o odhlášení si časový limit prodlužují, ale po sobě musí vrátit původní',
            );
        } finally {
            set_time_limit($puvodniLimit);
        }
    }

    private function zajistiMailyDoSouboru(): void
    {
        if (! defined('MAILY_DO_SOUBORU')) {
            // jistota je jistota
            define('MAILY_DO_SOUBORU', sys_get_temp_dir() . '/' . uniqid('test_maily_do_souboru.log'));
        }
    }

    private function serazeniNeplaticiAKategorie(
        \DateTimeInterface $nejblizsiHromadneOdhlasovaniKdy,
        \DateTimeInterface $ted,
        \DateTimeInterface $platnostZpetneKDatu,
        HromadneOdhlaseniNeplaticu $hromadneOdhlaseniNeplaticu,
    ): array {
        $generator = $hromadneOdhlaseniNeplaticu->neplaticiAKategorie(
            $nejblizsiHromadneOdhlasovaniKdy,
            $platnostZpetneKDatu,
            $ted,
        );
        $neplaticiAKategorieScalar = [];
        foreach ($generator as $zaznam) {
            self::assertInstanceOf(\Uzivatel::class, $zaznam['neplatic']);
            /** @var \Uzivatel $neplatic */
            $neplatic = $zaznam['neplatic'];
            self::assertInstanceOf(KategorieNeplatice::class, $zaznam['kategorie_neplatice']);
            /** @var KategorieNeplatice $kategorieNeplatice */
            $kategorieNeplatice = $zaznam['kategorie_neplatice'];
            $neplaticiAKategorieScalar[] = [
                'neplatic'            => $neplatic->id(),
                'kategorie_neplatice' => $kategorieNeplatice->ciselnaKategoriiNeplatice(),
            ];
        }
        usort(
            $neplaticiAKategorieScalar,
            static fn (array $nejakyZaznam, array $jinyZanam) => $nejakyZaznam['neplatic'] <=> $jinyZanam['neplatic'],
        );

        return $neplaticiAKategorieScalar;
    }

    /**
     * @return int[]
     */
    private function idckaPrihlasenychAktivit(\Uzivatel $uzivatel): array
    {
        $idckaPrihlasenychAktivit = array_map(
            static fn (Aktivita $aktivita) => $aktivita->id(),
            $uzivatel->aktivityRyzePrihlasene(),
        );
        sort($idckaPrihlasenychAktivit);

        return $idckaPrihlasenychAktivit;
    }
}
