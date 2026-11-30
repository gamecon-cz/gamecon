<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Upomínky dostanou symbol %platba_ze_zahranici%: dlužníkovi, který není z Česka, se tam vypíše upozornění, že koruny
// ze zahraničního účtu nejsou platba SEPA a banka si za ně strhne poplatek, a který QR kód použít; Čechovi nic.
// Hodnota začíná prázdným řádkem, proto symbol patří hned za větu o QR kódu z výchozího znění. Kde tu větu CFO přepsal,
// přidá se symbol na konec textu. Vlastní znění (`upominka_vlastni_zneni`) se nemění, symbol se v něm jen nabízí.
// `zmeneno_kdy = zmeneno_kdy` zařídí, aby to nevypadalo jako úprava od CFO.
$this->q(<<<'SQL'
UPDATE emailova_sablona
SET text        = REPLACE(
        text,
        'popř. využít platební QR kód přiložený níže.',
        'popř. využít platební QR kód přiložený níže.%platba_ze_zahranici%'
    ),
    zmeneno_kdy = zmeneno_kdy
WHERE kod LIKE 'upominka\_%'
    AND LOCATE('%platba_ze_zahranici%', text) = 0
SQL);

$this->q(<<<'SQL'
UPDATE emailova_sablona
SET text        = CONCAT(TRIM(TRAILING '\n' FROM text), '%platba_ze_zahranici%'),
    zmeneno_kdy = zmeneno_kdy
WHERE kod LIKE 'upominka\_%'
    AND LOCATE('%platba_ze_zahranici%', text) = 0
SQL);
