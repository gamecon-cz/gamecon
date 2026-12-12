<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Praktické informace: data v textu stránky mají mít vždy rok. Zástupné symboly s formátem
// FORMAT_DATUM_LETOS (tvar „19. 7.“) se přepnou na FORMAT_DATUM_STANDARD („19. 7. 2027“).
// Týká se to jen textu této stránky; harmonogram (widget `terminy`) rok píše sám.

$this->q(<<<'SQL'
UPDATE stranky
SET obsah = REPLACE(obsah, 'FORMAT_DATUM_LETOS', 'FORMAT_DATUM_STANDARD')
WHERE url_stranky = 'prakticke-informace'
    AND obsah LIKE '%|datum:FORMAT_DATUM_LETOS%'
SQL,
);
