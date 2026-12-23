<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Bingo z jednání rady v adminu skončilo, založila ho 2026-11-17-034322_bingo.php.
// Nejdřív tabulky, které na ostatní odkazují cizím klíčem.
$this->q(<<<'SQL'
DROP TABLE IF EXISTS bingo_karta_pole, bingo_zazneni, bingo_karta, bingo_jednani, bingo_fraze
SQL,
);

// 116 = právo na panel Bingo
$this->q(<<<'SQL'
DELETE FROM prava_role WHERE id_prava = 116
SQL,
);
$this->q(<<<'SQL'
DELETE FROM r_prava_soupis WHERE id_prava = 116
SQL,
);
