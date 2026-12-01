<?php

/**
 * Generuje SQL příkazy pro uzavření financí ročníku (před překlopením ROCNIK).
 *
 * nazev: SQL update pro uzavření financí
 * ikona: database
 * pravo: 113
 * submenu_group: 2
 * submenu_order: 2
 */

const GENEROVAT_KLIC = 'generovat_update_zustatku';

$zobrazVysledek = !empty($_POST[GENEROVAT_KLIC]);

?>
<h2>SQL update pro uzavření financí (překlápění ročníku)</h2>

<?php if (!$zobrazVysledek): ?>
    <form method="post">
        <button type="submit" value="1" name="<?= GENEROVAT_KLIC ?>">
            Vygenerovat SQL příkazy pro uzavření financí ročníku <?= ROCNIK ?>
        </button>
    </form>
<?php else: ?>
    <p>
        SQL příkazy pro uzavření ročníku <?= ROCNIK ?>. Po provedení na DB
        všechny výsledky výpočtu peněz <strong>už nebudou platit</strong>
        až do překlopení <code>ROCNIK</code> na další ročník.
    </p>
    <?php
    $sqlParts = [
        <<<SQL
-- smazat všechny místnosti, aby se mohly nahrát každý rok znovu a nehrozilo, že to někdo začne zadávat k aktivitám, když to ještě není nahrané
DELETE FROM akce_lokace WHERE TRUE;
DELETE FROM lokace WHERE TRUE;
SQL,
    ];
    $uzavreniFinanci = new \Gamecon\Uzivatel\UzavreniFinanciRocniku();
    $vsechnaIds      = dbOneArray('SELECT DISTINCT id_uzivatele FROM uzivatele_hodnoty');
    foreach (array_chunk($vsechnaIds, 100) as $chunkIds) {
        foreach (\Uzivatel::zIds($chunkIds) as $uzivatel) {
            $sqlParts[] = $uzavreniFinanci->sestavUpdateUzivatele($uzivatel);
        }
        \Uzivatel::smazCache();
    }
    ?>
    <textarea style="width:100%;height:400px"><?= htmlspecialchars(implode("\n", $sqlParts)) ?></textarea>
<?php endif; ?>
