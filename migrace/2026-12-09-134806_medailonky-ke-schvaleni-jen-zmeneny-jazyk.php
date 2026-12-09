<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// A profile text waiting for approval keeps only the language the Game Master changed: NULL = left as published
// (an empty string is a deleted text, so a change). The approval then writes only the changed languages and cannot
// revert a text an organizer edited in the admin meanwhile (see Gamecon\Uzivatel\MedailonekKeSchvaleni).
// MODIFY is repeatable.
$this->q(<<<'SQL'
ALTER TABLE medailonky_ke_schvaleni
    MODIFY COLUMN o_sobe LONGTEXT NULL DEFAULT NULL COMMENT 'NULL = vypravěč český text neměnil',
    MODIFY COLUMN o_sobe_en LONGTEXT NULL DEFAULT NULL COMMENT 'NULL = vypravěč anglický text neměnil'
SQL,
);

// Rows that wait now were stored with a copy of both texts. A copy that equals the published text was not changed;
// compared the way MedailonekKeSchvaleni::normalizujText() does (line ends, BINARY as the collation ignores case).
// A copy that differs stays and is approved as before.
$this->q(<<<'SQL'
UPDATE medailonky_ke_schvaleni
JOIN medailonky ON medailonky.id_uzivatele = medailonky_ke_schvaleni.id_uzivatele
SET medailonky_ke_schvaleni.o_sobe = IF(
        BINARY TRIM(REPLACE(REPLACE(medailonky_ke_schvaleni.o_sobe, '\r\n', '\n'), '\r', '\n'))
            = BINARY TRIM(REPLACE(REPLACE(medailonky.o_sobe, '\r\n', '\n'), '\r', '\n')),
        NULL,
        medailonky_ke_schvaleni.o_sobe
    ),
    medailonky_ke_schvaleni.o_sobe_en = IF(
        BINARY TRIM(REPLACE(REPLACE(medailonky_ke_schvaleni.o_sobe_en, '\r\n', '\n'), '\r', '\n'))
            = BINARY TRIM(REPLACE(REPLACE(COALESCE(medailonky.o_sobe_en, ''), '\r\n', '\n'), '\r', '\n')),
        NULL,
        medailonky_ke_schvaleni.o_sobe_en
    )
WHERE medailonky_ke_schvaleni.schvaleno IS NULL
SQL,
);

// Nothing differs from the published texts any more (an organizer wrote the same text in the admin): nothing to approve.
$this->q(<<<'SQL'
DELETE FROM medailonky_ke_schvaleni
WHERE schvaleno IS NULL
    AND o_sobe IS NULL
    AND o_sobe_en IS NULL
SQL,
);
