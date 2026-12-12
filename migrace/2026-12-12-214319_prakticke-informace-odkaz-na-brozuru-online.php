<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Praktické informace: odstavec o orientační brožuře odkazuje jen na PDF. Brožura je teď i stránkou webu
// (/brozura, migrace stranka-brozura), tak se na konec toho odstavce přidá věta s odkazem na ni.
//
// Text na ostré upravují pořadatelé v adminu, takže se nepřepisuje natvrdo uloženou verzí: text se rozdělí na
// odstavce (úseky mezi prázdnými řádky, zalomení \r\n z textarey i \n) a věta se připíše jen k obyčejnému
// odstavci s odkazem na PDF brožury. Když pořadatelé odkaz přesunuli do seznamu, tabulky, citace, nadpisu
// nebo HTML bloku, věta by na konci bloku rozbila vykreslení, a tak se nic nemění (odkaz na brožuru se pak
// doplní v adminu). Stejně tak se nic nemění, když text na stránku brožury už odkazuje (relativně i absolutně),
// nebo když se text nepodaří rozdělit. Odkaz je relativní (`brozura`, web má `<base href>` na kořen), ať míří
// na stránku stejného prostředí, ne vždy na ostrou. Opakované spuštění nic nezmění.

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

// už tam odkaz je (`](brozura)`, `](brozura#obsah)`, `](/brozura)`, `](https://gamecon.cz/brozura)`)
if (preg_match('~\]\(\s*(?:https?://[^/\s)]+)?/?brozura(?:[#?\s)])~iu', $obsah) === 1) {
    return;
}

$veta = 'Stejná brožura je i [přímo na webu](brozura): otevře se hned, bez stahování, a v telefonu se čte pohodlněji než PDF.';

// Rozdělení podle prázdných řádků je lineární, na rozdíl od hledání odstavce regulárním výrazem s předvýhledem
// na každém znaku, který u dlouhého odstavce vyčerpá zásobník JIT. Oddělovače zůstanou v poli (liché prvky).
$casti = preg_split('~(\R[ \t]*\R(?:[ \t]*\R)*)~u', $obsah, -1, PREG_SPLIT_DELIM_CAPTURE);
if ($casti === false) {
    return;
}

$upraveno = false;
foreach ($casti as $index => $cast) {
    if ($index % 2 === 1 || preg_match('~brozura_\d{4}\.pdf~i', $cast) !== 1) {
        continue;
    }
    // obyčejný odstavec: nezačíná odrážkou, číslováním, tabulkou, citací, nadpisem, HTML, odsazeným kódem ani kódem v ohradě
    if (preg_match('@^(?:[ \t]{4,}|\t|[-*+][ \t]|[>|#<]|```|~~~|\d+[.)][ \t]|\[[^\]]*\]:)@u', $cast) === 1) {
        return;
    }
    $casti[$index] = rtrim($cast) . ' ' . $veta;
    $upraveno      = true;
    break;
}
if (!$upraveno) {
    return;
}

$noveObsah = implode('', $casti);

$obsahSql = "'" . $this->connection->real_escape_string($noveObsah) . "'";
$this->q(<<<SQL
UPDATE stranky
SET obsah = {$obsahSql}
WHERE id_stranky = {$stranka['id_stranky']}
SQL,
);
