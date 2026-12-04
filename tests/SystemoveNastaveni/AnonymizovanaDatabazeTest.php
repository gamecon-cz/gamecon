<?php

declare(strict_types=1);

namespace Gamecon\Tests\SystemoveNastaveni;

use Gamecon\Role\Role;
use Gamecon\SystemoveNastaveni\AnonymizovanaDatabaze;
use Gamecon\SystemoveNastaveni\NastrojeDatabaze;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\ZpusobZobrazeniNaWebu;
use Ifsnop\Mysqldump\Mysqldump;

class AnonymizovanaDatabazeTest extends AbstractTestDb
{
    protected static bool $disableStrictTransTables = true;

    private static string $anonymniDatabaze;

    protected static function keepTestClassDbChangesInTransaction(): bool
    {
        return false;
    }

    protected static function keepSingleTestMethodDbChangesInTransaction(): bool
    {
        return false;
    }

    protected static function resetDbAfterClass(): bool
    {
        return true;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // PID musí zůstat na konci jména, jinak ho úklid v `_zavadec.php` nepozná
        // a cizí běh tuhle databázi smaže, i když ji tenhle test právě používá.
        self::$anonymniDatabaze = DB_NAME . '_anonym_' . getmypid();

        dbQuery("INSERT INTO uzivatele_hodnoty SET
            id_uzivatele = 100,
            login_uzivatele = 'testuser',
            jmeno_uzivatele = 'Jan',
            prijmeni_uzivatele = 'Novák',
            ulice_a_cp_uzivatele = 'Ulice 1',
            mesto_uzivatele = 'Praha',
            stat_uzivatele = 1,
            psc_uzivatele = '11000',
            telefon_uzivatele = '+420123456789',
            datum_narozeni = '1990-01-01',
            heslo_md5 = 'hash',
            email1_uzivatele = 'jan.novak@example.com',
            mrtvy_mail = 0,
            forum_razeni = '',
            random = '',
            zustatek = 0,
            pohlavi = 'm',
            registrovan = NOW(),
            ubytovan_s = '',
            nechce_ubytovani = 1,
            poznamka = '',
            pomoc_typ = '',
            pomoc_vice = '',
            op = '',
            zpusob_zobrazeni_na_webu = 2,
            infopult_poznamka = ''
        ");

        dbQuery("INSERT INTO medailonky SET id_uzivatele = 100, o_sobe = 'Osobní info', drd = 'DRD info'");

        dbQuery("INSERT INTO stranky SET url_stranky = 'test', obsah = 'Kontakt: jan.novak@example.com', poradi = 1");

        // a speaker of the lecture archive under the civil name of user 100, and a group without a user
        dbQuery(<<<'SQL'
            INSERT INTO archiv_prednasek_prednasejici (id_prednasejiciho, jmeno, id_uzivatele)
            VALUES (990001, 'Jan Novák', 100), (990002, 'Skupina bez uživatele', NULL)
            SQL);

        self::vlozRadekDoKazdePrilisCitliveTabulky();
        self::vlozRezervaciKostymu();
    }

    /**
     * Rezervace kostýmu nemá vlastní cizí klíč na uživatele, posun ID se do ní dostane kaskádou z přihlášky.
     */
    private static function vlozRezervaciKostymu(): void
    {
        dbQuery(<<<'SQL'
            INSERT INTO akce_seznam SET nazev_akce = 'Larp s kostýmy', rok = 2026, typ = 2
            SQL);
        $idAktivity = dbInsertId();
        dbQuery(<<<'SQL'
            INSERT INTO akce_prihlaseni SET id_akce = $0, id_uzivatele = 100, id_stavu_prihlaseni = 0
            SQL, [$idAktivity]);
        dbQuery(<<<'SQL'
            INSERT INTO kostym SET nazev = 'Plášť', popis = '', velikost = 'm', miry = '', strih = 'unisex', kategorie = '',
                stav = 'k_dispozici', interni_poznamka = 'Daroval Jan Novák'
            SQL);
        $idKostymu = dbInsertId();
        dbQuery(<<<'SQL'
            INSERT INTO kostym_rezervace SET id_kostymu = $0, id_akce = $1, id_uzivatele = 100, rezervoval = 100,
                rezervovano = NOW()
            SQL, [$idKostymu, $idAktivity]);
    }

    /**
     * Without a row in the source an emptied table would look the same as a table nobody empties.
     */
    private static function vlozRadekDoKazdePrilisCitliveTabulky(): void
    {
        $radkyPodleTabulky = [
            '_vars' => <<<'SQL'
                INSERT INTO _vars SET name = 'test', value = 'x'
                SQL,
            'platby' => <<<'SQL'
                INSERT INTO platby SET id_uzivatele = 100, castka = 1, rok = 2026, provedeno = NOW(), provedl = 100
                SQL,
            'akce_import' => <<<'SQL'
                INSERT INTO akce_import SET id_uzivatele = 100, google_sheet_id = 'sheet'
                SQL,
            'uzivatele_url' => <<<'SQL'
                INSERT INTO uzivatele_url SET id_uzivatele = 100, url = 'jan-novak'
                SQL,
            'obnova_hesla_log' => <<<'SQL'
                INSERT INTO obnova_hesla_log SET ip = '192.0.2.1', id_uzivatele = 100, odeslano = 1
                SQL,
            'google_api_user_tokens' => <<<'SQL'
                INSERT INTO google_api_user_tokens SET user_id = 100, google_client_id = 'client', tokens = 'tokens'
                SQL,
            'google_drive_dirs' => <<<'SQL'
                INSERT INTO google_drive_dirs SET user_id = 100, dir_id = 'dir', original_name = 'dir'
                SQL,
            'uzivatele_slucovani_log' => <<<'SQL'
                INSERT INTO uzivatele_slucovani_log
                SET id_smazaneho_uzivatele = 100, id_noveho_uzivatele = 101,
                    zustatek_smazaneho_puvodne = 0, zustatek_noveho_puvodne = 0, zustatek_noveho_aktualne = 0,
                    email_smazaneho = 'jan.novak@example.com', email_noveho_puvodne = 'honza@example.com', email_noveho_aktualne = 'honza@example.com'
                SQL,
            'newsletter_prihlaseni' => <<<'SQL'
                INSERT INTO newsletter_prihlaseni SET email = 'jan.novak@example.com'
                SQL,
            'newsletter_prihlaseni_log' => <<<'SQL'
                INSERT INTO newsletter_prihlaseni_log SET email = 'jan.novak@example.com', stav = 'prihlasen'
                SQL,
            'uzivatele_hodnoty_log' => <<<'SQL'
                INSERT INTO uzivatele_hodnoty_log SET id_uzivatele = 100, sloupec = 'jmeno_uzivatele', stara_hodnota = 'Jan', nova_hodnota = 'Honza'
                SQL,
            'slevove_kody' => <<<'SQL'
                INSERT INTO slevove_kody SET kod = 'SLEVA', createdBy = 100, createdAt = NOW()
                SQL,
            'akce_tym' => <<<'SQL'
                INSERT INTO akce_tym SET id = 1, kod = 1, nazev = 'Tým Nováků', id_kapitan = 100
                SQL,
            'akce_tym_akce' => <<<'SQL'
                INSERT INTO akce_tym_akce SET id_tymu = 1, id_akce = 1
                SQL,
            'akce_tym_prihlaseni' => <<<'SQL'
                INSERT INTO akce_tym_prihlaseni SET id_tymu = 1, id_uzivatele = 100
                SQL,
            'log_udalosti' => <<<'SQL'
                INSERT INTO log_udalosti SET id_logujiciho = 100, zprava = 'Gratulujeme týmu Nováků', metadata = '{"ucastnik":100}', rok = 2026
                SQL,
            'slevy' => <<<'SQL'
                INSERT INTO slevy SET id_uzivatele = 100, castka = 1, rok = 2026, poznamka = 'Honza dostal slevu'
                SQL,
            'upominka_dluznika_log' => <<<'SQL'
                INSERT INTO upominka_dluznika_log SET id_uzivatele = 100, typ_upominky = 'prvni', dluh = 1, rocnik = 2026, odeslal = 100
                SQL,
            'upominka_vlastni_zneni' => <<<'SQL'
                INSERT INTO upominka_vlastni_zneni SET rocnik = 2026, predmet = 'Předmět', text = 'Text', zmenil = 100
                SQL,
            'uzivatele_trvala_prihlaseni' => <<<'SQL'
                INSERT INTO uzivatele_trvala_prihlaseni SET id_uzivatele = 100, token_hash = SHA2('token', 256)
                SQL,
            'prihlaseni_qr' => <<<'SQL'
                INSERT INTO prihlaseni_qr
                SET kod_hash = SHA2('kod', 256), cislo = 42, nabidka_cisel = '17,42,88', do_adminu = 0,
                    ip = '192.0.2.1', prohlizec = 'Firefox',
                    vytvoreno_unix = UNIX_TIMESTAMP(), id_uzivatele = 100, schvaleno_unix = UNIX_TIMESTAMP()
                SQL,
            'akce_mladsi_ucastnik_sef_informovan' => <<<'SQL'
                INSERT INTO akce_mladsi_ucastnik_sef_informovan SET id_log = 1, jak = 'email'
                SQL,
            'bingo_fraze' => <<<'SQL'
                INSERT INTO bingo_fraze SET id = 1, text = 'To probereme mimo jednání', id_autora = 100
                SQL,
            'bingo_karta' => <<<'SQL'
                INSERT INTO bingo_karta SET id = 1, id_jednani = 1, id_uzivatele = 100
                SQL,
            'bingo_karta_pole' => <<<'SQL'
                INSERT INTO bingo_karta_pole SET id_karty = 1, pozice = 0, id_fraze = 1
                SQL,
            'bingo_zazneni' => <<<'SQL'
                INSERT INTO bingo_zazneni SET id_jednani = 1, id_fraze = 1, id_uzivatele = 100, kdy = NOW()
                SQL,
            'ai_pripojeni' => <<<'SQL'
                INSERT INTO ai_pripojeni SET poskytovatel = 'anthropic', zasifrovany_token = 'x', prostredi = 'test'
                SQL,
            // medailonek uživatele 100 vkládá setUp
            'medailonky_ke_schvaleni' => <<<'SQL'
                INSERT INTO medailonky_ke_schvaleni SET id_uzivatele = 100, o_sobe = 'Text ke schválení'
                SQL,
            'kostym_vydej' => <<<'SQL'
                INSERT INTO kostym_vydej SET id_kostymu = 1, id_uzivatele = 100, vydano = NOW(), poznamka = 'Honza ho roztrhl'
                SQL,
            'uzivatele_push_subscriptions' => <<<'SQL'
                INSERT INTO uzivatele_push_subscriptions
                SET id_uzivatele = 100, id_trvaleho_prihlaseni = 1, endpoint = 'https://fcm.googleapis.com/fcm/send/abc',
                    p256dh = 'klic', auth = 'auth', vapid_verejny_klic = 'vapid', origin = 'https://gamecon.cz'
                SQL,
            'push_notifikace_odeslani' => <<<'SQL'
                INSERT INTO push_notifikace_odeslani
                SET id_odesilatele = 100, id_prijemce = 100, typ = 'obecna', odeslano_unix = UNIX_TIMESTAMP()
                SQL,
        ];

        self::assertEqualsCanonicalizing(
            AnonymizovanaDatabaze::PRILIS_CITLIVE_TABULKY,
            array_keys($radkyPodleTabulky),
            'Pro každou citlivou tabulku musí test vložit řádek',
        );

        // the activity and the second user that these rows point at do not exist
        dbQuery('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($radkyPodleTabulky as $vlozeniRadku) {
                dbQuery($vlozeniRadku);
            }
        } finally {
            dbQuery('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public static function tearDownAfterClass(): void
    {
        $connection = dbConnectTemporary();
        dbQuery(sprintf('DROP DATABASE IF EXISTS `%s`', self::$anonymniDatabaze), null, $connection);
        parent::tearDownAfterClass();
    }

    public function testObnovVytvoriFunkcniAnonymniDatabazi(): void
    {
        $systemoveNastaveni = SystemoveNastaveni::zGlobals();
        $nastrojeDatabaze = new NastrojeDatabaze($systemoveNastaveni);

        $anonymizovanaDatabaze = new AnonymizovanaDatabaze(
            DB_NAME,
            self::$anonymniDatabaze,
            $systemoveNastaveni,
            $nastrojeDatabaze,
        );

        $connection = $this->pripojeniKPrazdneAnonymniDatabazi();

        $anonymizovanaDatabaze->obnov($connection);

        // anonymous DB should have the tables
        $tablesResult = mysqli_query($connection, sprintf("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '%s'", self::$anonymniDatabaze));
        $tables = array_column(mysqli_fetch_all($tablesResult, MYSQLI_ASSOC), 'TABLE_NAME');
        self::assertContains('uzivatele_hodnoty', $tables, 'Anonymní databáze by měla obsahovat tabulku uzivatele_hodnoty');
        self::assertContains('stranky', $tables, 'Anonymní databáze by měla obsahovat tabulku stranky');
        self::assertContains('medailonky', $tables, 'Anonymní databáze by měla obsahovat tabulku medailonky');

        // sensitive tables should be empty
        foreach (AnonymizovanaDatabaze::PRILIS_CITLIVE_TABULKY as $sensitivniTabulka) {
            $countResult = mysqli_query($connection, sprintf('SELECT COUNT(*) as cnt FROM `%s`.`%s`', self::$anonymniDatabaze, $sensitivniTabulka));
            $count = mysqli_fetch_assoc($countResult)['cnt'];
            self::assertSame('0', $count, "Tabulka {$sensitivniTabulka} by měla být prázdná");
        }

        // user ID should be anonymized (different from original 100)
        $originalIdResult = mysqli_query($connection, sprintf(
            'SELECT COUNT(*) as cnt FROM `%s`.uzivatele_hodnoty WHERE id_uzivatele = 100',
            self::$anonymniDatabaze,
        ));
        self::assertSame('0', mysqli_fetch_assoc($originalIdResult)['cnt'], 'Původní ID 100 by nemělo existovat');

        $usersResult = mysqli_query($connection, sprintf(
            'SELECT id_uzivatele, login_uzivatele, jmeno_uzivatele, email1_uzivatele FROM `%s`.uzivatele_hodnoty WHERE id_uzivatele != %d',
            self::$anonymniDatabaze,
            \Uzivatel::SYSTEM,
        ));
        $users = mysqli_fetch_all($usersResult, MYSQLI_ASSOC);

        // should have the anonymized original user + admin user
        self::assertGreaterThanOrEqual(2, count($users), 'Měli by být alespoň 2 uživatelé (anonymizovaný + admin)');

        // check admin user exists
        $adminResult = mysqli_query($connection, sprintf(
            "SELECT id_uzivatele, login_uzivatele FROM `%s`.uzivatele_hodnoty WHERE login_uzivatele = '%s'",
            self::$anonymniDatabaze,
            AnonymizovanaDatabaze::ADMIN_LOGIN,
        ));
        $admin = mysqli_fetch_assoc($adminResult);
        self::assertNotNull($admin, 'Admin uživatel by měl existovat');

        // admin should have organizer role
        $roleResult = mysqli_query($connection, sprintf(
            'SELECT id_role FROM `%s`.uzivatele_role WHERE id_uzivatele = %d',
            self::$anonymniDatabaze,
            $admin['id_uzivatele'],
        ));
        $roles = array_column(mysqli_fetch_all($roleResult, MYSQLI_ASSOC), 'id_role');
        self::assertContains((string) Role::ORGANIZATOR, $roles, 'Admin by měl mít roli organizátora');
        self::assertContains((string) Role::CFO, $roles, 'Admin by měl mít roli správce financí');

        // emails in stranky should be anonymized
        $strankyResult = mysqli_query($connection, sprintf(
            "SELECT obsah FROM `%s`.stranky WHERE url_stranky = 'test'",
            self::$anonymniDatabaze,
        ));
        $stranka = mysqli_fetch_assoc($strankyResult);
        self::assertNotNull($stranka, 'Stránka by měla existovat');
        self::assertStringNotContainsString('jan.novak@example.com', $stranka['obsah'], 'Email by měl být anonymizován');
        self::assertStringContainsString('foo@example.com', $stranka['obsah'], 'Email by měl být nahrazen za foo@example.com');

        // medailonky should be anonymized
        $medailonkyResult = mysqli_query($connection, sprintf(
            'SELECT o_sobe, drd FROM `%s`.medailonky',
            self::$anonymniDatabaze,
        ));
        $medailonky = mysqli_fetch_all($medailonkyResult, MYSQLI_ASSOC);
        foreach ($medailonky as $medailonek) {
            self::assertSame('', $medailonek['o_sobe'], 'Medailonek o_sobe by měl být prázdný');
            self::assertSame('', $medailonek['drd'], 'Medailonek drd by měl být prázdný');
        }

        // a speaker linked to an account loses the name that would tell whose the account is, a group keeps its own
        $prednasejiciResult = mysqli_query($connection, sprintf(
            'SELECT id_prednasejiciho, jmeno, id_uzivatele FROM `%s`.archiv_prednasek_prednasejici WHERE id_prednasejiciho IN (990001, 990002) ORDER BY id_prednasejiciho',
            self::$anonymniDatabaze,
        ));
        $prednasejici = mysqli_fetch_all($prednasejiciResult, MYSQLI_ASSOC);
        self::assertSame(['Přednášející 990001', 'Skupina bez uživatele'], array_column($prednasejici, 'jmeno'));
        self::assertNotSame('100', $prednasejici[0]['id_uzivatele'], 'Napojení přednášejícího by se mělo posunout s ID uživatele');

        // user personal data should be anonymized
        $anonymUsersResult = mysqli_query($connection, sprintf(
            "SELECT jmeno_uzivatele, prijmeni_uzivatele, telefon_uzivatele, ulice_a_cp_uzivatele, nechce_ubytovani FROM `%s`.uzivatele_hodnoty WHERE login_uzivatele != '%s' AND id_uzivatele != %d",
            self::$anonymniDatabaze,
            AnonymizovanaDatabaze::ADMIN_LOGIN,
            \Uzivatel::SYSTEM,
        ));
        $anonymUsers = mysqli_fetch_all($anonymUsersResult, MYSQLI_ASSOC);
        foreach ($anonymUsers as $anonymUser) {
            self::assertSame('', $anonymUser['jmeno_uzivatele'], 'Jméno by mělo být prázdné');
            self::assertSame('', $anonymUser['prijmeni_uzivatele'], 'Příjmení by mělo být prázdné');
            self::assertSame('0', $anonymUser['nechce_ubytovani'], 'Volba nechce ubytování by měla být vynulovaná');
        }

        $zpusobyZobrazeniResult = mysqli_query($connection, sprintf(
            "SELECT zpusob_zobrazeni_na_webu FROM `%s`.uzivatele_hodnoty WHERE login_uzivatele != '%s' AND id_uzivatele != %d",
            self::$anonymniDatabaze,
            AnonymizovanaDatabaze::ADMIN_LOGIN,
            \Uzivatel::SYSTEM,
        ));
        $zpusobyZobrazeni = array_column(mysqli_fetch_all($zpusobyZobrazeniResult, MYSQLI_ASSOC), 'zpusob_zobrazeni_na_webu');
        foreach ($zpusobyZobrazeni as $zpusobZobrazeni) {
            self::assertSame(
                (string) ZpusobZobrazeniNaWebu::POUZE_PREZDIVKA->value,
                $zpusobZobrazeni,
                'Způsob zobrazení na webu by měl být po anonymizaci resetovaný na pouze přezdívku',
            );
        }

        $interniPoznamkyResult = mysqli_query($connection, sprintf(
            <<<'SQL'
                SELECT interni_poznamka FROM `%s`.kostym
                SQL,
            self::$anonymniDatabaze,
        ));
        foreach (array_column(mysqli_fetch_all($interniPoznamkyResult, MYSQLI_ASSOC), 'interni_poznamka') as $interniPoznamka) {
            self::assertSame('', $interniPoznamka, 'Interní poznámka kostýmu by měla být prázdná');
        }

        // the reservation follows the registration's shifted user id through the cascade
        $rezervaceResult = mysqli_query($connection, sprintf(
            <<<'SQL'
                SELECT kostym_rezervace.id_uzivatele, kostym_rezervace.rezervoval, akce_prihlaseni.id_uzivatele AS prihlaseny
                FROM `%1$s`.kostym_rezervace
                LEFT JOIN `%1$s`.akce_prihlaseni
                    ON akce_prihlaseni.id_akce = kostym_rezervace.id_akce
                    AND akce_prihlaseni.id_uzivatele = kostym_rezervace.id_uzivatele
                SQL,
            self::$anonymniDatabaze,
        ));
        $rezervace = mysqli_fetch_all($rezervaceResult, MYSQLI_ASSOC);
        self::assertCount(1, $rezervace, 'Rezervace kostýmu by měla zůstat');
        self::assertNotSame('100', $rezervace[0]['id_uzivatele'], 'ID uživatele v rezervaci by mělo být posunuté');
        self::assertSame($rezervace[0]['id_uzivatele'], $rezervace[0]['prihlaseny'], 'Rezervace by měla stát na přihlášce');
        self::assertSame($rezervace[0]['id_uzivatele'], $rezervace[0]['rezervoval'], 'Kdo rezervoval by se měl posunout stejně');

        // posazen in uzivatele_role should be anonymized to fixed timestamp (except admin added after anonymization)
        $roleTimesResult = mysqli_query($connection, sprintf(
            'SELECT DISTINCT posazen FROM `%s`.uzivatele_role WHERE id_uzivatele != %d',
            self::$anonymniDatabaze,
            $admin['id_uzivatele'],
        ));
        $posazenValues = array_column(mysqli_fetch_all($roleTimesResult, MYSQLI_ASSOC), 'posazen');
        foreach ($posazenValues as $posazen) {
            self::assertSame('1970-01-01 01:01:01', $posazen, 'Časy posazen by měly být anonymizovány');
        }
    }

    public function testObnovNenechaDocasnyDump(): void
    {
        $predtim = self::docasneDumpy();
        $nastrojeDatabaze = new NastrojeDatabaze(SystemoveNastaveni::zGlobals());

        $this->anonymizovanaDatabaze($nastrojeDatabaze)->obnov($this->pripojeniKPrazdneAnonymniDatabazi());

        self::assertSame([], array_values(array_diff(self::docasneDumpy(), $predtim)));
    }

    public function testObnovNenechaDocasnyDumpAniKdyzDumpSelze(): void
    {
        $predtim = self::docasneDumpy();
        $nastrojeDatabaze = $this->createMock(NastrojeDatabaze::class);
        $nastrojeDatabaze->method('vytvorMysqldumpHlavniDatabaze')->willReturn($this->dumpKteryNedobehne());

        $chyba = null;
        try {
            $this->anonymizovanaDatabaze($nastrojeDatabaze)->obnov($this->pripojeniKPrazdneAnonymniDatabazi());
        } catch (\RuntimeException $zachycena) {
            $chyba = $zachycena;
        }

        self::assertSame('Dump nedoběhl', $chyba?->getMessage());
        self::assertSame([], array_values(array_diff(self::docasneDumpy(), $predtim)));
    }

    public function testExportNenechaDocasneSoubory(): void
    {
        self::zalozDatabaziProExport();
        $predtim = self::docasneDumpy();
        $rozepsanePredtim = self::rozepsaneArchivy();
        $nastrojeDatabaze = new NastrojeDatabaze(SystemoveNastaveni::zGlobals());

        self::sOdlozenymExportem(function () use ($nastrojeDatabaze) {
            $this->anonymizovanaDatabaze($nastrojeDatabaze)->exportujDoSouboru();

            self::assertFileExists(AnonymizovanaDatabaze::cestaExportu());
        });

        self::assertSame([], array_values(array_diff(self::docasneDumpy(), $predtim)));
        self::assertSame([], array_values(array_diff(self::rozepsaneArchivy(), $rozepsanePredtim)));
    }

    public function testExportNenechaRozepsanyArchivKdyzHoNelzePrejmenovat(): void
    {
        self::zalozDatabaziProExport();
        $rozepsanePredtim = self::rozepsaneArchivy();
        $nastrojeDatabaze = new NastrojeDatabaze(SystemoveNastaveni::zGlobals());

        self::sOdlozenymExportem(function () use ($nastrojeDatabaze) {
            // a folder in the export's place makes the final rename fail, after the archive was written
            mkdir(AnonymizovanaDatabaze::cestaExportu(), 0750, true);
            set_error_handler(static fn (): bool => true);
            try {
                $this->anonymizovanaDatabaze($nastrojeDatabaze)->exportujDoSouboru();
            } finally {
                restore_error_handler();
                rmdir(AnonymizovanaDatabaze::cestaExportu());
            }
        });

        self::assertSame([], array_values(array_diff(self::rozepsaneArchivy(), $rozepsanePredtim)));
    }

    public function testExportNenechaDocasneSouboryAniKdyzDumpSelze(): void
    {
        $predtim = self::docasneDumpy();
        $nastrojeDatabaze = $this->createMock(NastrojeDatabaze::class);
        $nastrojeDatabaze->method('vytvorMysqldumpAnonymniDatabaze')->willReturn($this->dumpKteryNedobehne());

        $chyba = null;
        self::sOdlozenymExportem(function () use ($nastrojeDatabaze, &$chyba) {
            try {
                $this->anonymizovanaDatabaze($nastrojeDatabaze)->exportujDoSouboru();
            } catch (\RuntimeException $zachycena) {
                $chyba = $zachycena;
            }
        });

        self::assertSame('Dump nedoběhl', $chyba?->getMessage());
        self::assertSame([], array_values(array_diff(self::docasneDumpy(), $predtim)));
    }

    private function anonymizovanaDatabaze(NastrojeDatabaze $nastrojeDatabaze): AnonymizovanaDatabaze
    {
        return new AnonymizovanaDatabaze(
            DB_NAME,
            self::$anonymniDatabaze,
            SystemoveNastaveni::zGlobals(),
            $nastrojeDatabaze,
        );
    }

    private function pripojeniKPrazdneAnonymniDatabazi(): \mysqli
    {
        $connection = dbConnectionAnonymDb();
        mysqli_query($connection, sprintf('DROP DATABASE IF EXISTS `%s`', self::$anonymniDatabaze));
        mysqli_query($connection, sprintf('CREATE DATABASE `%s` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci', self::$anonymniDatabaze));
        mysqli_query($connection, sprintf('USE `%s`', self::$anonymniDatabaze));

        return $connection;
    }

    private function dumpKteryNedobehne(): Mysqldump
    {
        $mysqldump = $this->createMock(Mysqldump::class);
        $mysqldump->method('start')->willReturnCallback(static function (string $soubor): void {
            file_put_contents($soubor, '-- polovina dumpu');

            throw new \RuntimeException('Dump nedoběhl');
        });

        return $mysqldump;
    }

    /**
     * @return list<string>
     */
    private static function docasneDumpy(): array
    {
        clearstatcache();

        return glob(sys_get_temp_dir() . '/anonymizovana_databaze_*') ?: [];
    }

    /**
     * @return list<string>
     */
    private static function rozepsaneArchivy(): array
    {
        clearstatcache();

        return glob(AnonymizovanaDatabaze::cestaExportu() . '*.tmp') ?: [];
    }

    private static function zalozDatabaziProExport(): void
    {
        mysqli_query(dbConnectionAnonymDb(), sprintf(
            <<<'SQL'
                CREATE DATABASE IF NOT EXISTS `%s`
                SQL,
            DB_ANONYM_NAME,
        ));
    }

    /**
     * The export has a fixed path, so a file a developer already has there is put aside and back.
     * The unique name keeps an interrupted run's copy from being overwritten by the next one.
     */
    private static function sOdlozenymExportem(callable $test): void
    {
        $cestaExportu = AnonymizovanaDatabaze::cestaExportu();
        $odlozeny = $cestaExportu . '.pred-testem-' . uniqid('', true);
        if (is_file($cestaExportu)) {
            rename($cestaExportu, $odlozeny);
        }
        try {
            $test();
        } finally {
            if (is_file($cestaExportu)) {
                unlink($cestaExportu);
            }
            if (is_file($odlozeny)) {
                rename($odlozeny, $cestaExportu);
            }
        }
    }

    public function testNelzeAnonymizovatDoStejneDatabaze(): void
    {
        $this->expectException(\LogicException::class);

        $systemoveNastaveni = SystemoveNastaveni::zGlobals();
        new AnonymizovanaDatabaze(
            DB_NAME,
            DB_NAME,
            $systemoveNastaveni,
            new NastrojeDatabaze($systemoveNastaveni),
        );
    }
}
