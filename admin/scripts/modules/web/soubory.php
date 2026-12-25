<?php

use Gamecon\Web\NahravaniPoCastech;
use Gamecon\Web\NahravaniPoCastechPozadavek;
use Gamecon\Web\SouboryWebu;

/**
 * PDF, dokumenty, zvuk, archivy, tabulky a obrázky ke stažení, na které odkazují texty webu
 *
 * nazev: Soubory
 * ikona: file-arrow-up
 * pravo: 105
 * submenu_group: 3
 * submenu_order: 1
 * submenu_skupina: Soubory a komunikace
 */

/**
 * @var Uzivatel $u
 */

$nahravaniPoCastech = NahravaniPoCastech::proUzivatele($u->id());
NahravaniPoCastechPozadavek::obslouzPokudJe($nahravaniPoCastech);

$souboryWebu = new SouboryWebu(poCastech: $nahravaniPoCastech);
$souboryWebu->zpracujPost();

echo $souboryWebu->html();
