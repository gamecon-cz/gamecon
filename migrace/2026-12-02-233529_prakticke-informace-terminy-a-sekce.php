<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Praktické informace: termíny ročníku byly v textu stránky jako odstavce se zástupnými symboly
// (%PRVNI_VLNA_KDY|datum:…%) a neodlišovalo se, co už proběhlo. Nahradí je widget `terminy`
// (Gamecon\Web\TerminyGameconu) pod vlastním nadpisem a značka `(navigace-sekci)` rozdělí stránku
// na sekce s navigací (Gamecon\Web\NavigaceSekci).
//
// Blok termínů se nahradí, jen když odpovídá vzoru (od „Letos GameCon proběhne“ po řádek
// s uzávěrkou jídla). Kdyby ho mezitím někdo v adminu přestavěl, zůstane, jak je, a widget
// se vloží ručně: `## Důležité termíny` a pod něj `(widget:terminy)`.

$stranka = $this->q(<<<'SQL'
SELECT id_stranky, obsah
FROM stranky
WHERE url_stranky = 'prakticke-informace'
SQL,
)->fetch_assoc();
if (!$stranka) {
    return;
}
$obsah = $stranka['obsah'];

if (!str_contains($obsah, '(widget:terminy)')) {
    // blok nesmí přeskočit nadpis, jinak by s ním zmizely celé sekce stránky
    $obsah = preg_replace(
        '~^Letos GameCon proběhne (?:(?!^#).)*?%JIDLO_LZE_OBJEDNAT_A_MENIT_DO_DNE[^%]*%[^\r\n]*~msu',
        "## Důležité termíny\r\n\r\n(widget:terminy)",
        $obsah,
        1,
    ) ?? throw new RuntimeException('Blok termínů v Praktických informacích nešel prohledat: ' . preg_last_error_msg());
}

if (!str_contains($obsah, '(navigace-sekci)')) {
    // hned pod hlavní nadpis, ať je značka v adminu vidět
    // prázdné řádky kolem, jinak by ji Markdown slepil s dalším odstavcem
    $obsah = preg_replace('~^(#[^#\r\n][^\r\n]*)(\R)~u', '$1$2$2(navigace-sekci)$2$2', $obsah, 1, $pridano)
        ?? throw new RuntimeException('Nadpis Praktických informací nešel prohledat: ' . preg_last_error_msg());
    if ($pridano === 0) {
        $obsah = "(navigace-sekci)\r\n\r\n" . $obsah;
    }
}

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
