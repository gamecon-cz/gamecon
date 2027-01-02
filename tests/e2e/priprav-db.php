<?php

declare(strict_types=1);

// Databázi DB_NAME zahodí a postaví znovu, proto smí běžet jen v jednorázovém kontejneru web-e2e.
if (PHP_SAPI !== 'cli' || getenv('E2E_DATABAZE') !== '1') {
    fwrite(STDERR, "Spouštěj přes `make test-e2e`.\n");
    exit(1);
}

// migrace nad prázdnou databází si jen v testech doplní nastavení, která na čerstvém ročníku nemají loňskou hodnotu
define('UNIT_TESTS', true);

require __DIR__ . '/../../nastaveni/zavadec-zaklad.php';

// ne přímo konstantami, PHPStan by za ně dosadil hodnoty z vývojového nastavení
$konstanty = get_defined_constants();
$server = (string) $konstanty['DB_SERV'];
$databaze = (string) $konstanty['DB_NAME'];
if ($server !== 'sql.e2e' || ! str_starts_with($databaze, 'gamecon_test_')) {
    fwrite(STDERR, "Odmítám mazat databázi {$databaze} na {$server}.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
(new Gamecon\Tests\Db\DbWrapper())->resetTestDb();
// nové spojení nastaví @rocnik
dbClose();

const HESLO = 'E2e-heslo-123';

// prezence jde zapisovat jen do konce GameConu a kousek po něm, testy mají projít v kterýkoli den roku
$upraveno = dbQuery(<<<'SQL'
UPDATE systemove_nastaveni SET hodnota = $0, vlastni = 1 WHERE klic = 'GC_BEZI_DO'
SQL, [ROCNIK . '-12-31 23:59:59']);
if (dbAffectedOrNumRows($upraveno) < 1) {
    fwrite(STDERR, "Nastavení GC_BEZI_DO v databázi chybí.\n");
    exit(1);
}

$uzivatel = static function (int $id, string $login, string $jmeno, string $email): void {
    dbQuery(<<<'SQL'
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele, heslo_md5)
VALUES ($0, $1, $2, 'Testovací', $3, $4)
SQL, [$id, $login, $jmeno, $email, password_hash(HESLO, PASSWORD_DEFAULT)]);
};
$role = static function (int $idRole, string $kod, array $prava): void {
    dbQuery(<<<'SQL'
INSERT INTO role_seznam(id_role, kod_role, nazev_role, popis_role, vyznam_role, typ_role, rocnik_role)
VALUES ($0, $1, $1, $1, $1, $2, @rocnik)
SQL, [$idRole, $kod, Gamecon\Role\Role::TYP_TRVALA]);
    foreach ($prava as $idPrava) {
        dbQuery(<<<'SQL'
INSERT IGNORE INTO r_prava_soupis(id_prava, jmeno_prava, popis_prava) VALUES ($0, $1, $1)
SQL, [$idPrava, "Právo {$idPrava}"]);
        dbQuery(<<<'SQL'
INSERT INTO prava_role(id_role, id_prava) VALUES ($0, $1)
SQL, [$idRole, $idPrava]);
    }
};
$posad = static function (int $idUzivatele, int $idRole): void {
    dbQuery(<<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role) VALUES ($0, $1)
SQL, [$idUzivatele, $idRole]);
};

$uzivatel(9001, 'e2e-spravce', 'Správce', 'e2e-spravce@example.invalid');
$uzivatel(9002, 'e2e-vypravec', 'Vypravěč', 'e2e-vypravec@example.invalid');
$uzivatel(9003, 'e2e-ucastnik', 'Účastník', 'e2e-ucastnik@example.invalid');
// začátek "> utíká i z atributu v uvozovkách
$uzivatel(9004, '"><img src=x onerror="window.__xss=1">', '<b data-xss>Zlý</b>', 'e2e-zly@example.invalid');
$uzivatel(9005, 'e2e-nahradnik', 'Náhradník', 'e2e-nahradnik@example.invalid');

$role(8001, 'E2E_SPRAVCE', array_values(Gamecon\Pravo::dejIdsVsechPrav()));
$role(8002, 'E2E_VYPRAVEC', [109]);
// bez zvoleného vzhledu by admin při prvním otevření překryl stránku dialogem
dbQuery(<<<'SQL'
INSERT INTO uzivatele_vzhled_adminu(id_uzivatele, vzhled) VALUES (9001, 'klasicky'), (9002, 'klasicky')
SQL);
$posad(9001, 8001);
$posad(9002, 8002);
$prihlasenNaGc = Gamecon\Role\Role::PRIHLASEN_NA_LETOSNI_GC;
foreach ([9003, 9004, 9005] as $idUzivatele) {
    $posad($idUzivatele, $prihlasenNaGc);
}

dbQuery(<<<'SQL'
INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m, zacatek, konec)
VALUES
    (7001, 'E2E běžící hra', 'e2e-bezici', 1, $0, 1, '', 0, 10, 0, 0, NOW() - INTERVAL 5 MINUTE, NOW() + INTERVAL 55 MINUTE)
SQL, [ROCNIK]);
dbQuery(<<<'SQL'
INSERT INTO akce_organizatori(id_akce, id_uzivatele) VALUES (7001, 9002)
SQL);
dbQuery(<<<'SQL'
INSERT INTO akce_prihlaseni(id_akce, id_uzivatele, id_stavu_prihlaseni) VALUES (7001, 9004, 0)
SQL);

dbQuery(<<<'SQL'
INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m, teamova, team_min, team_max)
VALUES (7002, 'E2E týmovka', 'e2e-tymovka', 1, $0, 1, '', 0, 10, 0, 0, 1, 1, 4)
SQL, [ROCNIK]);
dbQuery(<<<'SQL'
INSERT INTO akce_tym(id, kod, nazev, id_kapitan, zalozen, verejny, zamceny)
VALUES (7101, 710101, $0, 9003, NOW(), 0, 0)
SQL, [<<<'TEXT'
Tým "U nás" a 'jinde'
TEXT]);
dbQuery(<<<'SQL'
INSERT INTO akce_tym_akce(id_tymu, id_akce) VALUES (7101, 7002)
SQL);
dbQuery(<<<'SQL'
INSERT INTO akce_tym_prihlaseni(id_uzivatele, id_tymu) VALUES (9003, 7101)
SQL);

echo 'Připravena databáze ', DB_NAME, PHP_EOL;
