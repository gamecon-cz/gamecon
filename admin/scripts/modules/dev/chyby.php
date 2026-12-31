<?php

/**
 * nazev: Chyby
 * ikona: bug
 * pravo: 113
 * submenu_group: 1
 * submenu_order: 3
 */

use Gamecon\Cas\DateTimeCz;
use Gamecon\XTemplate\XTemplate;
use Gamecon\Vyjimkovac\VyjimkovacChyba;

$db         = new EPDO('sqlite:' . LOGY . '/chyby.sqlite');
$ignorovane = json_decode($_COOKIE['ignorovaneChyby'] ?? '[]');

if (post('vyresit')) {
    // dbQa() escapuje pro MySQL, SQLite zpětná lomítka nezná
    $db->query('DELETE FROM chyby WHERE rowid IN(' . implode(',', array_map('intval', explode(',', post('vyresit')))) . ')');
    back();
}

if (post('smazatIgnorovanouHodnotu')) {
    $ignorovane = array_diff($ignorovane, [post('smazatIgnorovanouHodnotu')]);
    setcookie('ignorovaneChyby', json_encode($ignorovane), 2 ** 31 - 1);
    back();
}

if (post('pridatIgnorovanouHodnotu')) {
    $ignorovane[] = post('pridatIgnorovanouHodnotu');
    setcookie('ignorovaneChyby', json_encode($ignorovane), 2 ** 31 - 1);
    back();
}

// zobrazení specifické výjimky
if (get(VyjimkovacChyba::VYJIMKA)) {
    $BEZ_DEKORACE         = true;
    $dotaz                = 'SELECT vyjimka FROM chyby WHERE rowid = ' . $db->qv(get(VyjimkovacChyba::VYJIMKA));
    $serializovanaVyjimka = $db->query($dotaz)->fetchColumn();
    if (!$serializovanaVyjimka) {
        echo "Výjimka s rowid '" . htmlspecialchars(get(VyjimkovacChyba::VYJIMKA)) . "' neexistuje.";
    }
    $vyjimka = unserialize(base64_decode($serializovanaVyjimka));
    if (!$vyjimka) {
        echo "Výjimku s rowid '" . htmlspecialchars(get(VyjimkovacChyba::VYJIMKA)) . "' nelze načíst.";
    }
    try {
        (new Tracy\BlueScreen)->render($vyjimka);
        // hack na změnu pozadí, aby bylo jasné, že vidíme preview
        echo '<style>#tracy-bs-error { background-color: #45f; }</style>';
    } catch (Throwable $e2) {
        echo "Výjimku s rowid '" . htmlspecialchars(get(VyjimkovacChyba::VYJIMKA)) . "' nelze zobrazit.";
    }

    return;
}

// zobrazení přehledu všech výjimek
$ignorovaneSql       = array_map([$db, 'quote'], $ignorovane);
$ignorovaneSql       = implode(',', $ignorovaneSql);
$ignorovaneSqlZpravy = array_map(function (
    $e,
) use
(
    $db,
) {
    return $db->quote(explode('|', $e)[1] ?? '');
}, $ignorovane);
$ignorovaneSqlZpravy = implode(',', $ignorovaneSqlZpravy);
$chybyExists         = $db->fetchSingleValue(<<<SQLITE
SELECT 1 
FROM sqlite_master 
WHERE type='table' AND name='chyby'
SQLITE,
);

$o = $chybyExists
    ? $db->query("
          SELECT
            *,
            COUNT(1) as vyskytu,
            COUNT(DISTINCT uzivatel) as uzivatelu,
            MAX(vznikla) as posledni,
            GROUP_CONCAT(rowid) as ids,
            GROUP_CONCAT(uzivatel, '<br>') as uzivatele,
            rowid
          FROM chyby
          WHERE
            uzivatel IS NULL AND zprava NOT IN ($ignorovaneSqlZpravy) OR
            uzivatel || '|' || zprava NOT IN ($ignorovaneSql)
          GROUP BY zprava, soubor, radek, url
          ORDER BY posledni DESC
        ")->fetchAll(PDO::FETCH_ASSOC)
    : [];

$t = new XTemplate(__DIR__ . '/chyby.xtpl');

foreach ($o as $r) {
    // počet uživatelů česky
    if ($r['uzivatelu'] == 1) {
        $r['uzivatelu'] .= ' uživatel';
    } elseif ($r['uzivatelu'] && $r['uzivatelu'] < 5) {
        $r['uzivatelu'] .= ' uživatelé';
    } else {
        $r['uzivatelu'] .= ' uživatelů';
    }
    // čas
    $posledniJakoObjekt  = DateTimeCz::zTimestampu((int)$r['posledni']);
    $r['posledni']       = $posledniJakoObjekt->relativni();
    $r['posledniPresne'] = $posledniJakoObjekt->formatCasStandard();
    // zvýraznění url
    $r['soubor'] = strtr($r['soubor'], '\\', '/');
    $r['soubor'] = strrafter($r['soubor'], '/');
    $r['zdroj']  = $r['zdroj']
        ? '&emsp;«&emsp;<a href="' . $r['zdroj'] . '">' . $r['zdroj'] . '</a>'
        : '';
    // odkaz na detail
    if ($r['vyjimka'] && $r['jazyk'] == 'php') {
        $t->assign('detailUrl', VyjimkovacChyba::urlDetailuChyby((int)$r['rowid']));
        $t->parse('chyby.chyba.detailUrl');
    }
    // výstup
    $t->assign($r);
    $t->parse('chyby.chyba');
}

foreach ($ignorovane as $ignorovanaPolozka) {
    $t->assign('hodnota', $ignorovanaPolozka);
    $t->parse('chyby.ignorovany');
}

$t->parse('chyby');
$t->out('chyby');
