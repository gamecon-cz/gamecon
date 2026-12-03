<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// E-mail CFO a IT, když se první hromadné odhlášení neplatičů zpozdí až za otevření vlny aktivit a kvůli tomu
// se nespustí (admin/cron/jobs/odhlaseni_neplaticu.php, Trello 1464). INSERT IGNORE, aby opakované spuštění
// nepřepsalo text upravený v adminu. V textu není apostrof ani zpětné lomítko, stačí ho tedy dát do uvozovek.
$this->q(<<<'SQL'
INSERT IGNORE INTO emailova_sablona (kod, predmet, text)
VALUES (
'cfo_odhlaseni_neplaticu_preskoceno',
'Hromadné odhlášení neplatičů NEPROBĚHLO',
'Ahoj,

první hromadné odhlášení neplatičů NEPROBĚHLO, nikdo z neplatičů nebyl odhlášen.

Důvod: %duvod%

Odhlášení se schválně nespustilo: vlna aktivit už je (nebo mohla být) otevřená a odhlášení by zrušilo i přihlášky, které si účastníci ve vlně právě udělali.

Co s tím: neplatiče buď odhlas ručně v adminu, nebo počkej na druhé hromadné odhlášení, které proběhne %druhe_odhlasovani%.

GameCon'
)
SQL);
