<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// A Game Master's bio in English next to the Czech one: Game Masters run games in both languages and a foreign one
// may write only English (see Gamecon\Uzivatel\TextOSobe). NULL or empty = no English text. The comments start with
// "markdown", so the admin form (DbFormGc) gives both columns the markdown editor, and the text after the comma is
// the label of the editor (DbffMarkdownDirect::label()). The DrD profile (`drd`) stays Czech only, DrD is an archive.
$this->q(<<<'SQL'
ALTER TABLE medailonky
    MODIFY COLUMN o_sobe LONGTEXT NOT NULL COMMENT 'markdown, O sobě česky',
    ADD COLUMN IF NOT EXISTS o_sobe_en LONGTEXT NULL DEFAULT NULL COMMENT 'markdown, O sobě anglicky (prázdné = jen česky)'
        AFTER o_sobe
SQL,
);

// The text waiting for approval holds both languages: one submission from the settings is approved as a whole.
$this->q(<<<'SQL'
ALTER TABLE medailonky_ke_schvaleni
    ADD COLUMN IF NOT EXISTS o_sobe_en LONGTEXT NULL DEFAULT NULL AFTER o_sobe
SQL,
);
