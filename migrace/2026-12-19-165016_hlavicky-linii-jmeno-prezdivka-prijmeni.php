<?php

declare(strict_types=1);
/** @var Godric\DbMigrations\Migration $this */

// Šéf sekce v hlavičce linie: místo jednoho pole „Karel „Shako“ Nejedlík“ zvlášť jméno, přezdívka a příjmení.
// Web je skládá jako Jméno „Přezdívka“ Příjmení (KontaktSefaLinie::slozJmeno()), uvozovky už nikdo nepíše ručně.

$this->q(<<<'SQL'
ALTER TABLE akce_typy_hlavicky
    ADD COLUMN IF NOT EXISTS prezdivka VARCHAR(255) DEFAULT NULL AFTER jmeno,
    ADD COLUMN IF NOT EXISTS prijmeni VARCHAR(255) DEFAULT NULL AFTER prezdivka
SQL,
);

$vysledek = $this->q(<<<'SQL'
SELECT id_typu, jmeno
FROM akce_typy_hlavicky
WHERE jmeno IS NOT NULL
  AND prezdivka IS NULL
  AND prijmeni IS NULL
SQL,
);
$hlavicky = $vysledek->fetch_all(MYSQLI_ASSOC);
$vysledek->close();

$uvozovky = '"\'„“”‚‘’»«';

foreach ($hlavicky as $hlavicka) {
    $celeJmeno = trim((string) preg_replace('~\s+~u', ' ', (string) $hlavicka['jmeno']));
    $prezdivka = null;
    $prijmeni = null;

    if (preg_match('~^(?<jmeno>[^' . $uvozovky . ']*?)\s*[' . $uvozovky . ']+(?<prezdivka>[^' . $uvozovky . ']+)[' . $uvozovky . ']+\s*(?<prijmeni>[^' . $uvozovky . ']*)$~u', $celeJmeno, $casti) === 1) {
        // Jméno „Přezdívka“ Příjmení, i s rovnými nebo jinými uvozovkami
        $jmeno = trim($casti['jmeno']);
        $prezdivka = trim($casti['prezdivka']);
        $prijmeni = trim($casti['prijmeni']);
    } elseif (preg_match('~[' . $uvozovky . ']~u', $celeJmeno) !== 1 && str_contains($celeJmeno, ' ')) {
        // Jméno Příjmení: jméno je první slovo, zbytek příjmení
        [$jmeno, $prijmeni] = explode(' ', $celeJmeno, 2);
    } else {
        // jedno slovo nebo tvar, kterému nerozumíme: zůstane celé ve jméně a v adminu se rozdělí ručně
        $jmeno = $celeJmeno;
    }

    $sqlHodnota = fn (?string $hodnota): string => $hodnota === null || $hodnota === ''
        ? 'NULL'
        : "'" . $this->connection->real_escape_string($hodnota) . "'";

    $idTypu = (int) $hlavicka['id_typu'];
    $jmenoSql = $sqlHodnota($jmeno);
    $prezdivkaSql = $sqlHodnota($prezdivka);
    $prijmeniSql = $sqlHodnota($prijmeni);

    $this->q(<<<SQL
UPDATE akce_typy_hlavicky
SET jmeno = {$jmenoSql},
    prezdivka = {$prezdivkaSql},
    prijmeni = {$prijmeniSql}
WHERE id_typu = {$idTypu}
SQL,
    );
}
