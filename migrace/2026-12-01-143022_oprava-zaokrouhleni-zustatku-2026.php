<?php

declare(strict_types=1);

use Symfony\Component\Filesystem\Filesystem;

/** @var Godric\DbMigrations\Migration $this */

// Karta 1522: uzavření ročníku 2026 (24. 11. 2026) zapsalo zůstatky do uzivatele_hodnoty.zustatek, který byl
// ještě int(11), takže se 40 zůstatků zaokrouhlilo na celé koruny. Předchozí migrace změnila sloupec na
// DECIMAL(10,2), tahle těm 40 účtům vrací přesný zůstatek. Po dohodě se opravuje jen rok 2026, zaokrouhlení
// ze starších uzavření necháváme být.
//
// Účet se změní, jen když má pořád zaokrouhlenou hodnotu z uzavření. Jinde (vývojová, testovací a anonymizovaná
// databáze, kde účet není nebo má zůstatek 0) migrace nic nezmění.

$typSloupce = $this->q(<<<'SQL'
SELECT DATA_TYPE, NUMERIC_SCALE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'uzivatele_hodnoty'
  AND COLUMN_NAME = 'zustatek'
SQL,
)->fetch_row();
if (strtolower((string)($typSloupce[0] ?? '')) !== 'decimal' || (int)($typSloupce[1] ?? 0) < 2) {
    throw new \RuntimeException('Sloupec uzivatele_hodnoty.zustatek ještě nemá haléře, přesné zůstatky by se znovu zaokrouhlily');
}

// id_uzivatele => [přesný zůstatek, zaokrouhlený zůstatek zapsaný při uzavření 2026]
$zustatky = [
    71   => ['79.08', 79],
    130  => ['-25.61', -26],
    148  => ['12.37', 12],
    243  => ['286.14', 286],
    497  => ['560.74', 561],
    502  => ['271.47', 271],
    510  => ['126.57', 127],
    590  => ['14.38', 14],
    625  => ['6.19', 6],
    644  => ['85.65', 86],
    731  => ['1110.97', 1111],
    745  => ['0.58', 1],
    749  => ['88.92', 89],
    763  => ['194.96', 195],
    785  => ['542.27', 542],
    786  => ['60.64', 61],
    1026 => ['-389.40', -389],
    1178 => ['58.93', 59],
    1311 => ['313.44', 313],
    1792 => ['786.43', 786],
    2397 => ['104.50', 105],
    3022 => ['29.15', 29],
    4283 => ['121.47', 121],
    4843 => ['429.52', 430],
    5100 => ['496.91', 497],
    5420 => ['149.38', 149],
    5473 => ['76.63', 77],
    6464 => ['82.25', 82],
    6476 => ['88.80', 89],
    6573 => ['-0.89', -1],
    6586 => ['7.42', 7],
    6924 => ['21.18', 21],
    6960 => ['1.46', 1],
    6989 => ['8.12', 8],
    7008 => ['0.74', 1],
    7010 => ['-0.64', -1],
    7145 => ['214.49', 214],
    7160 => ['-0.83', -1],
    7232 => ['229.79', 230],
    7324 => ['42.04', 42],
];

$preskocene = [];
foreach ($zustatky as $idUzivatele => [$presny, $zaokrouhleny]) {
    if (!preg_match('~^-?\d+\.\d{2}$~', $presny)) {
        throw new \LogicException("Přesný zůstatek účtu $idUzivatele musí být desetinné číslo s haléři: $presny");
    }
    // částka jde do SQL jako desetinný literál, MariaDB ji do DECIMAL zapíše přesně
    $this->q(sprintf(<<<'SQL'
UPDATE uzivatele_hodnoty SET zustatek = %s WHERE id_uzivatele = %d AND zustatek = %d
SQL,
        $presny,
        $idUzivatele,
        $zaokrouhleny,
    ));
    if ($this->connection->affected_rows !== 1) {
        $preskocene[] = $idUzivatele;
    }
}

if ($preskocene === []) {
    return;
}

$soucasneZustatky = [];
$vysledek = $this->q(sprintf(<<<'SQL'
SELECT id_uzivatele, zustatek FROM uzivatele_hodnoty WHERE id_uzivatele IN (%s)
SQL,
    implode(',', $preskocene),
));
foreach ($vysledek->fetch_all(MYSQLI_NUM) as [$idUzivatele, $zustatek]) {
    $soucasneZustatky[(int)$idUzivatele] = (string)$zustatek;
}

// Databáze, ve které se neopravilo nic a přeskočené účty v ní nejsou nebo mají zůstatek 0, nemá zůstatky
// z uzavření 2026 (vývojová, testovací, anonymizovaná). To je očekávané a nehlásí se, jinak by to spamovalo
// každý běh testů. Jakmile se ale aspoň jeden účet opravil, jde o ostrou nebo její kopii a hlásí se všechny.
$opraveno         = count($zustatky) - count($preskocene);
$nenuloveZustatky = array_filter(
    $soucasneZustatky,
    static fn(string $zustatek) => (float)$zustatek !== 0.0,
);
if ($opraveno === 0 && $nenuloveZustatky === []) {
    return;
}

$radky = [];
foreach ($preskocene as $idUzivatele) {
    [$presny, $zaokrouhleny] = $zustatky[$idUzivatele];
    $radky[]                 = sprintf(
        '  id_uzivatele %d: teď %s, čekal se zaokrouhlený %d, přesný je %s',
        $idUzivatele,
        $soucasneZustatky[$idUzivatele] ?? 'účet neexistuje',
        $zaokrouhleny,
        $presny,
    );
}
$zprava = sprintf(
    "Oprava zaokrouhlení zůstatků 2026 (karta 1522): opraveno %d z %d účtů. Tyto účty už neměly zaokrouhlenou hodnotu z uzavření, nezměnily se a je potřeba je zkontrolovat ručně:\n%s\n",
    $opraveno,
    count($zustatky),
    implode("\n", $radky),
);

// výstup migrace je vidět v logu nasazení (odpověď admin/deploy/migrace.php vypisuje GitHub Actions),
// v prohlížeči při automatické migraci a v konzoli; log na serveru vydrží déle než log nasazení
echo $zprava;
(new Filesystem())->mkdir(LOGY, 0775);
file_put_contents(LOGY . '/oprava-zaokrouhleni-zustatku-2026.log', date('Y-m-d H:i:s') . "\n" . $zprava, FILE_APPEND);
