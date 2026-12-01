<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Zůstatek z předchozích ročníků s haléři, stejný typ jako platby.castka. Celé číslo zaokrouhlilo
// při uzavření financí ročníku zůstatek z plateb v eurech (−25,61 Kč se uložilo jako −26 Kč).
$this->q(<<<'SQL'
ALTER TABLE uzivatele_hodnoty
    MODIFY zustatek DECIMAL(10, 2) NOT NULL DEFAULT 0
SQL,
);

// Záznam o sloučení uživatelů ukládá zůstatky obou účtů, s haléři stejně jako zůstatek samotný.
$this->q(<<<'SQL'
ALTER TABLE uzivatele_slucovani_log
    MODIFY zustatek_smazaneho_puvodne DECIMAL(10, 2) NOT NULL,
    MODIFY zustatek_noveho_puvodne    DECIMAL(10, 2) NOT NULL,
    MODIFY zustatek_noveho_aktualne   DECIMAL(10, 2) NOT NULL
SQL,
);
