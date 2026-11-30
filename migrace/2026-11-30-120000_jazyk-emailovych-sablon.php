<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Each e-mail template can have a wording per language: Czech (required, the rows that exist now) and English
// (optional, only for e-mails to participants, see EmailoveSablonyKatalog). Missing English falls back to Czech.
// The CHECK compares BINARY: the column collation utf8mb4_czech_ci ignores case and trailing spaces,
// so it would let 'EN' or 'en ' through, while Gamecon\Jazyk\Jazyk::tryFrom() accepts only the exact value.
$this->q(<<<'SQL'
ALTER TABLE emailova_sablona
    ADD COLUMN jazyk VARCHAR(5) NOT NULL DEFAULT 'cs' COLLATE utf8mb4_czech_ci
        COMMENT 'jazyk znění: cs, en' AFTER kod,
    DROP PRIMARY KEY,
    ADD PRIMARY KEY (kod, jazyk),
    ADD CONSTRAINT emailova_sablona_jazyk_znamy CHECK (BINARY jazyk IN ('cs', 'en'))
SQL,
);
