<?php

declare(strict_types=1);

namespace Gamecon\SystemoveNastaveni;

use Gamecon\Role\Role;
use Gamecon\Uzivatel\AnonymizovanyUzivatel;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class AnonymizovanaDatabaze
{
    public const ADMIN_LOGIN    = 'admin';
    public const ADMIN_PASSWORD = 'admin';

    /**
     * Emptied in the anonymized copy, because nothing anonymizes them: they hold credentials,
     * e-mail addresses, text typed by participants or user ids that the anonymization does not shift.
     */
    public const PRILIS_CITLIVE_TABULKY = [
        '_vars',
        'platby',
        'akce_import',
        'uzivatele_url',
        'obnova_hesla_log',          // IP address that asked for a reset of which account
        'google_api_user_tokens',    // OAuth tokens
        'google_drive_dirs',
        'uzivatele_slucovani_log',   // e-mail addresses of the merged accounts
        'newsletter_prihlaseni',
        'newsletter_prihlaseni_log',
        'uzivatele_hodnoty_log',     // old and new values of personal data
        'slevove_kody',
        'akce_tym',                  // team names are typed by participants
        'akce_tym_akce',
        'akce_tym_prihlaseni',
        'log_udalosti',              // messages with team names, metadata with participant ids
        'slevy',                     // notes about who got which discount
        'upominka_dluznika_log',     // debt per user
        'upominka_vlastni_zneni',
        'uzivatele_trvala_prihlaseni', // hashes of persistent login tokens
        'prihlaseni_qr',             // IP address and browser of devices logged in with a QR code, and by whom
        'akce_mladsi_ucastnik_sef_informovan', // who was younger than the activity's age, from the real birth date
        'bingo_fraze',               // phrases from council meetings, internal
        'bingo_karta',
        'bingo_karta_pole',
        'bingo_zazneni',
        'ai_pripojeni',              // AI API tokens, encrypted, but a developer's copy has no use for them
        'medailonky_ke_schvaleni',   // texts written by storytellers, not yet public
        'kostym_vydej',              // notes on who returned which costume damaged
        'uzivatele_push_subscriptions', // addresses of devices at push services and their keys
        'push_notifikace_odeslani',  // who sent a push notification to whom
    ];

    public static function vytvorZGlobals(): self
    {
        global $systemoveNastaveni;

        return new static(
            DB_NAME,
            \DB_ANONYM_NAME,
            $systemoveNastaveni,
            new NastrojeDatabaze($systemoveNastaveni),
        );
    }

    private bool $jsmeNaLocale;

    public function __construct(
        string                   $zdrojovaDatabaze,
        private string           $anonymniDatabaze,
        SystemoveNastaveni       $systemoveNastaveni,
        private NastrojeDatabaze $nastrojeDatabaze,
    ) {
        $this->jsmeNaLocale = $systemoveNastaveni->jsmeNaLocale();
        if ($anonymniDatabaze === $zdrojovaDatabaze) {
            throw new \LogicException("Anonymní a současná databáze nemůžou být stejné: '$zdrojovaDatabaze'");
        }
    }

    public function obnov(?\mysqli $dbConnectionAnonymDb = null): void
    {
        $dbConnectionAnonymDb = $dbConnectionAnonymDb ?? dbConnectionAnonymDb();

        $this->obnovAnonymniDatabazi($dbConnectionAnonymDb);

        $this->zkopirujData($dbConnectionAnonymDb);

        $this->anonymizujData($dbConnectionAnonymDb);

        if (func_num_args() === 0) {
            $dbConnectionAnonymDb = dbConnectionAnonymDb(); // nevím proč, ale pokud použiju předchozí connection, tak se admin uživatel přidá někam do voidu
        }
        $this->pridejAdminUzivatele($dbConnectionAnonymDb);
    }

    private function anonymizujData(\mysqli $dbConnectionAnonymDb)
    {
        $db = $this->anonymniDatabaze;
        $systemovyUzivatelId = \Uzivatel::SYSTEM;

        // Anonymizace ID uživatele — deterministický posun místo náhodného, aby nedocházelo ke kolizím
        $offset = random_int(1_000_000, 9_000_000);
        mysqli_query($dbConnectionAnonymDb, "SET FOREIGN_KEY_CHECKS = 0");
        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                UPDATE `{$db}`.uzivatele_hodnoty
                SET id_uzivatele = id_uzivatele + $offset
                WHERE id_uzivatele != $systemovyUzivatelId
            SQL,
        );
        mysqli_query($dbConnectionAnonymDb, "SET FOREIGN_KEY_CHECKS = 1");

        // Kaskádní aktualizace ID ve všech závislých tabulkách
        $fkResult = mysqli_query($dbConnectionAnonymDb, <<<SQL
            SELECT TABLE_NAME, COLUMN_NAME
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = '{$db}'
                AND REFERENCED_TABLE_NAME = 'uzivatele_hodnoty'
                AND REFERENCED_COLUMN_NAME = 'id_uzivatele'
        SQL);
        while ($fk = mysqli_fetch_assoc($fkResult)) {
            mysqli_query(
                $dbConnectionAnonymDb,
                "UPDATE `{$db}`.`{$fk['TABLE_NAME']}` SET `{$fk['COLUMN_NAME']}` = `{$fk['COLUMN_NAME']}` + $offset WHERE `{$fk['COLUMN_NAME']}` != $systemovyUzivatelId",
            );
        }

        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                UPDATE `{$db}`.stranky
                SET obsah = REGEXP_REPLACE(obsah, '[a-zA-Z_0-9.]+@[a-zA-Z_0-9.]+', 'foo@example.com')
                WHERE TRUE
            SQL,
        );

        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                UPDATE `{$db}`.uzivatele_hodnoty
                SET {$this->sqlSetProAnonymizaciUzivatele()}
                WHERE TRUE
            SQL,
        );

        $medailonkyData = AnonymizovanyUzivatel::vytvorAnonymniMedailonkoveDaje();
        $medailonkySet  = implode(', ', array_map(
            fn($key, $value) => "$key = '$value'",
            array_keys($medailonkyData),
            array_values($medailonkyData),
        ));
        mysqli_query($dbConnectionAnonymDb, "UPDATE `{$db}`.`medailonky` SET $medailonkySet WHERE TRUE");

        // The archive of lectures keeps a speaker's name as the spreadsheet or an administrator wrote it, often the
        // civil name of someone the web shows only by nickname (the web names a linked speaker by the account).
        // Next to the link to the account it would tell whose the pseudonymous account is.
        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                UPDATE `{$db}`.archiv_prednasek_prednasejici
                SET jmeno = CONCAT('Přednášející ', id_prednasejiciho)
                WHERE id_uzivatele IS NOT NULL
            SQL,
        );

        mysqli_query($dbConnectionAnonymDb, "UPDATE `{$db}`.uzivatele_role SET `posazen` = '1970-01-01 01:01:01' WHERE TRUE");
        mysqli_query($dbConnectionAnonymDb, "UPDATE `{$db}`.akce_prihlaseni_log SET `kdy` = '1970-01-01 01:01:01' WHERE TRUE");
        // the costume rental's internal notes may name people (who brought it, who damaged it)
        mysqli_query($dbConnectionAnonymDb, <<<SQL
            UPDATE `{$db}`.kostym SET `interni_poznamka` = '' WHERE TRUE
            SQL);
    }

    private function pridejAdminUzivatele(\mysqli $dbConnectionAnonymDb)
    {
        // na toto heslo nespoléhat - raději použít konstantu UNIVERZALNI_HESLO
        $passwordHash = password_hash(self::ADMIN_PASSWORD, PASSWORD_DEFAULT);
        $adminLogin   = self::ADMIN_LOGIN;
        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
INSERT INTO `{$this->anonymniDatabaze}`.uzivatele_hodnoty
    SET id_uzivatele = null,
        login_uzivatele = '{$adminLogin}',
        jmeno_uzivatele = '{$adminLogin}',
        prijmeni_uzivatele = 'adminovec',
        ulice_a_cp_uzivatele = '',
        mesto_uzivatele = '',
        stat_uzivatele = -1,
        psc_uzivatele = '',
        telefon_uzivatele= '',
        datum_narozeni = NOW(),
        heslo_md5 = '$passwordHash',
        email1_uzivatele = '{$adminLogin}.gamecon@example.com',
        nechce_maily = null,
        mrtvy_mail = 0,
        forum_razeni= '',
        random = '',
        zustatek = 0,
        pohlavi = 'm',
        registrovan = NOW(),
        ubytovan_s = '',
        nechce_ubytovani = 0,
        poznamka = '',
        pomoc_typ = '',
        pomoc_vice= '',
        op ='',
        potvrzeni_zakonneho_zastupce = NULL,
        infopult_poznamka= ''
SQL,
        );

        $id = mysqli_insert_id($dbConnectionAnonymDb);

        $idRoleOrganizator    = Role::ORGANIZATOR;
        $idRoleSpravceFinanci = Role::CFO;
        mysqli_query(
            $dbConnectionAnonymDb,
            "INSERT INTO `{$this->anonymniDatabaze}`.uzivatele_role (id_uzivatele, id_role, posazen, posadil) VALUES ($id, $idRoleOrganizator, NOW(), null), ($id, $idRoleSpravceFinanci, NOW(), null)",
        );
    }

    private function sqlSetProAnonymizaciUzivatele(): string
    {
        return AnonymizovanyUzivatel::sqlSetProAnonymizaci();
    }

    private function obnovAnonymniDatabazi(\mysqli $dbConnectionAnonymDb): void
    {
        if ($this->jsmeNaLocale) {
            $this->smazVytvorAnonymniDatabazi($dbConnectionAnonymDb);
        } else {
            $this->vycistiAnonymniDatabazi($dbConnectionAnonymDb);
        }
    }

    private function smazVytvorAnonymniDatabazi(\mysqli $dbConnectionAnonymDb): void
    {
        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                DROP DATABASE IF EXISTS `{$this->anonymniDatabaze}`
            SQL,
        );
        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                CREATE DATABASE `{$this->anonymniDatabaze}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci
            SQL,
        );
        mysqli_query(
            $dbConnectionAnonymDb,
            <<<SQL
                USE `{$this->anonymniDatabaze}`
            SQL,
        );
    }

    private function vycistiAnonymniDatabazi(\mysqli $dbConnectionAnonymDb): void
    {
        $this->nastrojeDatabaze->vymazVseZDatabaze($this->anonymniDatabaze, $dbConnectionAnonymDb);
    }

    private function zkopirujData(
        \mysqli $dbConnectionAnonymDb,
    ): void {
        $tempFile = tempnam(sys_get_temp_dir(), 'anonymizovana_databaze_');
        try {
            /*
            * DEFINER vyžaduje SUPER privileges https://stackoverflow.com/questions/44015692/access-denied-you-need-at-least-one-of-the-super-privileges-for-this-operat
            * ale nás definer nezajímá, tak ho zahodíme
            */
            $mysqldump = $this->nastrojeDatabaze->vytvorMysqldumpHlavniDatabaze([
                'skip-definer' => true,
            ]);
            $mysqldump->start($tempFile);
            NastrojeDatabaze::removeDefiners($tempFile);

            (new \MySQLImport($dbConnectionAnonymDb))->load($tempFile);
        } finally {
            // the dump is a copy of the source database before anonymization
            @unlink($tempFile);
        }

        mysqli_query($dbConnectionAnonymDb, "SET FOREIGN_KEY_CHECKS = 0");
        foreach (self::PRILIS_CITLIVE_TABULKY as $prilisCitlivaTabulka) {
            mysqli_query($dbConnectionAnonymDb, "TRUNCATE TABLE `{$this->anonymniDatabaze}`.`$prilisCitlivaTabulka`");
        }
        mysqli_query($dbConnectionAnonymDb, "SET FOREIGN_KEY_CHECKS = 1");
    }

    public static function cestaExportu(): string
    {
        return ZALOHA_DB_SLOZKA . '/gc_anonymizovana_databaze.sql.gz';
    }

    public static function datumPoslednihoExportu(): ?\DateTimeImmutable
    {
        $cesta = self::cestaExportu();
        if (!file_exists($cesta)) {
            return null;
        }
        return (new \DateTimeImmutable())->setTimestamp(filemtime($cesta));
    }

    public function exportujDoSouboru(): void
    {
        $cesta = self::cestaExportu();
        (new Filesystem())->mkdir(dirname($cesta), 0750);
        $tempSqlFile = tempnam(sys_get_temp_dir(), 'anonymizovana_databaze_');
        // a name of this run's own, so that the cleanup cannot delete what an overlapping export is writing
        $tempGzFile = $cesta . '.' . uniqid('', true) . '.tmp';
        try {
            $mysqldump = $this->nastrojeDatabaze->vytvorMysqldumpAnonymniDatabaze([
                'skip-definer'     => true,
                'add-drop-table'   => true,
                'add-drop-trigger' => true,
            ]);
            $mysqldump->start($tempSqlFile);
            NastrojeDatabaze::removeDefiners($tempSqlFile);

            $sqlContent = file_get_contents($tempSqlFile);
            file_put_contents($tempGzFile, gzencode($sqlContent, 9));
            rename($tempGzFile, $cesta);
        } finally {
            @unlink($tempSqlFile);
            @unlink($tempGzFile);
        }
    }

    public function exportuj(): void
    {
        $cesta = self::cestaExportu();
        if (!file_exists($cesta)) {
            throw new \RuntimeException('Anonymizovaná databáze ještě nebyla vygenerována');
        }
        $request  = new Request();
        $response = (new BinaryFileResponse($cesta));
        $response->headers->set('Content-Type', 'application/gzip');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'gc_anonymizovana_databaze.sql.gz',
        )
                 ->prepare($request)
                 ->send();
    }
}
