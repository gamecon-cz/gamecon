<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Praktické informace: data v textu stránky mají mít vždy rok. Zástupné symboly s formátem
// FORMAT_DATUM_LETOS (tvar „19. 7.“) se přepnou na FORMAT_DATUM_STANDARD („19. 7. 2027“).
// Týká se to jen textu této stránky; harmonogram (widget `terminy`) rok píše sám.
//
// Zástupné symboly čte nahradPlaceholderyZaNastaveni() i s mezerami kolem a bez ohledu na velikost
// písmen (`%KLIC| datum: format_datum_letos %`), proto je stejně tolerantní i tohle přepsání,
// a proto se nepoužije SQL REPLACE, které velikost písmen rozlišuje.

$stranka = $this->q(<<<'SQL'
SELECT id_stranky, obsah
FROM stranky
WHERE url_stranky = 'prakticke-informace'
SQL,
)->fetch_assoc();
if (!$stranka) {
    return;
}

$obsah = preg_replace(
    '~(%[^%]*\|\s*datum\s*:\s*)FORMAT_DATUM_LETOS(?=\s*(?:[|:][^%]*)?%)~iu',
    '$1FORMAT_DATUM_STANDARD',
    $stranka['obsah'],
) ?? throw new RuntimeException('Text Praktických informací nešel prohledat: ' . preg_last_error_msg());

if ($obsah === $stranka['obsah']) {
    return;
}

$obsahSql = "'" . $this->connection->real_escape_string($obsah) . "'";
$this->q(<<<SQL
UPDATE stranky
SET obsah = {$obsahSql}
WHERE id_stranky = {$stranka['id_stranky']}
SQL,
);
