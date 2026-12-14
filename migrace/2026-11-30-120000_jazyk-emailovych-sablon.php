<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Each e-mail template can have a wording per language: Czech (required, the rows that exist now) and English
// (optional, only for e-mails to participants, see EmailoveSablonyKatalog). Missing English falls back to Czech.
// The CHECK compares BINARY: the column collation utf8mb4_czech_ci ignores case and trailing spaces,
// so it would let 'EN' or 'en ' through, while Gamecon\Jazyk\Jazyk::tryFrom() accepts only the exact value.
// Repeatable: IF NOT EXISTS skips what a previous run already added, and dropping and adding the primary key
// gives (kod, jazyk) whether it was (kod) or already (kod, jazyk).
$this->q(<<<'SQL'
ALTER TABLE emailova_sablona
    ADD COLUMN IF NOT EXISTS jazyk VARCHAR(5) NOT NULL DEFAULT 'cs' COLLATE utf8mb4_czech_ci
        COMMENT 'jazyk znění: cs, en' AFTER kod,
    DROP PRIMARY KEY,
    ADD PRIMARY KEY (kod, jazyk),
    ADD CONSTRAINT IF NOT EXISTS emailova_sablona_jazyk_znamy CHECK (BINARY jazyk IN ('cs', 'en'))
SQL,
);
