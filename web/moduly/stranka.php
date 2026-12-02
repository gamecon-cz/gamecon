<?php

use Gamecon\Web\NavigaceSekci;

/** @var Stranka|null $stranka */

if (empty($stranka)) {
    include __DIR__ . '/nenalezeno.php';
    return;
}

$this->blackarrowStyl(true);

$this->info()
    ->obrazek($stranka->obrazek())
    ->nazev($stranka->nadpis());

$typ = $stranka->typ();

$html = $stranka->html();
$tridy = 'stranka';
if ($stranka->isSNavigaciSekci()) {
    $navigaceSekci = new NavigaceSekci($html, $stranka->url());
    // bez nadpisů ## není co navigovat, stránka zůstane v obvyklé šířce
    if ($navigaceSekci->getPolozky() !== []) {
        $html  = $navigaceSekci->getHtml();
        $tridy .= ' stranka-se-sekcemi';
        $this->pridejJsSoubor(__DIR__ . '/../soubory/blackarrow/stranka/navigace-sekci.js');
    }
}

?>

<div class="<?= $tridy ?>">
    <?php
    if ($typ) { ?>
      <a class="stranka_zpet" href="<?= $typ->url() ?>">zpět na <?= $typ->nazev() ?></a>
    <?php
    } ?>
    <?= $html ?>
</div>
