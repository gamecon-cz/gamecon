<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Praktické informace: odstavec o orientační brožuře odkazuje jen na PDF. Brožura je teď i stránkou webu
// (/brozura, migrace stranka-brozura), tak se na konec toho odstavce přidá věta s odkazem na ni.
//
// Text na ostré upravují pořadatelé v adminu, takže se nepřepisuje natvrdo uloženou verzí: hledá se odstavec
// (úsek mezi prázdnými řádky) s odkazem na PDF brožury a jen k jeho konci se připíše věta. Odkaz je relativní
// (`brozura`, web má `<base href>` na kořen), ať míří na stránku stejného prostředí, ne vždy na ostrou.
// Kdo už na stránku brožury v textu odkazuje, nic nezmění. Opakované spuštění nic nezmění.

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

// už tam odkaz je (`](brozura)`, `](brozura#obsah)`, `](/brozura)`)
if (preg_match('~\]\(\s*/?brozura(?:[#?\s)])~iu', $obsah) === 1) {
    return;
}

$veta = 'Stejná brožura je i [přímo na webu](brozura): otevře se hned, bez stahování, a v telefonu se čte pohodlněji než PDF.';

// Text z adminu má zalomení \r\n (textarea), proto \R a odstavec se bere i s oddělovačem před sebou.
$noveObsah = preg_replace_callback(
    // odstavec: úsek bez prázdného řádku, který obsahuje odkaz na PDF brožury
    '~(?<predel>\A|\R[ \t]*\R)(?<odstavec>(?:(?!\R[ \t]*\R).)*?brozura_\d{4}\.pdf(?:(?!\R[ \t]*\R).)*)~su',
    static fn(array $nalez): string => $nalez['predel'] . rtrim($nalez['odstavec']) . ' ' . $veta,
    $obsah,
    1,
    $pocet,
) ?? throw new RuntimeException('Text Praktických informací nešel prohledat: ' . preg_last_error_msg());

if ($pocet === 0 || $noveObsah === $obsah) {
    return;
}

$obsahSql = "'" . $this->connection->real_escape_string($noveObsah) . "'";
$this->q(<<<SQL
UPDATE stranky
SET obsah = {$obsahSql}
WHERE id_stranky = {$stranka['id_stranky']}
SQL,
);
