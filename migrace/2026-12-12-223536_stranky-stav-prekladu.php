<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Which Czech content the English content of a CMS page (stranky.obsah_en) belongs to: the fingerprint (SHA-256) of the
// Czech text at the moment someone wrote the English one or confirmed that it still fits. When the Czech text changes
// later, the fingerprints differ and the admin shows the English content as outdated (Gamecon\Web\StavPrekladuStranek).
// A separate table, not columns of `stranky`: the generic admin form (DbFormGc) would show them as fields to edit.
// The fingerprint is of the text with line endings unified and trimmed, the form of the admin saves \r\n.
// Repeatable: IF NOT EXISTS, and the starting state (every English content that exists now fits its Czech one) is
// written only for pages that have no row yet.
$this->q(<<<'SQL'
CREATE TABLE IF NOT EXISTS stranky_stav_prekladu (
    id_stranky INT UNSIGNED NOT NULL,
    otisk_ceskeho_obsahu CHAR(64) NOT NULL
        COMMENT 'SHA-256 českého obsahu, ke kterému anglický obsah patří',
    potvrzeno_kdy DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    potvrdil BIGINT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (id_stranky),
    CONSTRAINT stranky_stav_prekladu_stranka FOREIGN KEY (id_stranky)
        REFERENCES stranky (id_stranky) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT stranky_stav_prekladu_potvrdil FOREIGN KEY (potvrdil)
        REFERENCES uzivatele_hodnoty (id_uzivatele) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_czech_ci
SQL,
);

$stranky = $this->q(<<<'SQL'
SELECT stranky.id_stranky, stranky.obsah
FROM stranky
LEFT JOIN stranky_stav_prekladu ON stranky_stav_prekladu.id_stranky = stranky.id_stranky
WHERE stranky_stav_prekladu.id_stranky IS NULL
  AND TRIM(COALESCE(stranky.obsah_en, '')) != ''
SQL,
)->fetch_all(MYSQLI_ASSOC);

foreach ($stranky as $stranka) {
    // the same as Gamecon\Web\StavPrekladuStranek::otisk()
    $otisk     = hash('sha256', trim(str_replace(["\r\n", "\r"], "\n", (string)$stranka['obsah'])));
    $idStranky = (int)$stranka['id_stranky'];
    $this->q(<<<SQL
INSERT IGNORE INTO stranky_stav_prekladu (id_stranky, otisk_ceskeho_obsahu)
VALUES ({$idStranky}, '{$otisk}')
SQL,
    );
}
