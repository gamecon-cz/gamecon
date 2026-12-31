<?php

use Gamecon\Report\QuickReportSqlGuard;

/**
 * nazev: Přidat quick report
 * ikona: circle-plus
 * pravo: 104
 */

function quickReportValidation(array $data)
{
    if (!$data['dotaz']) {
        throw new \LogicException('Chybi quick report dotaz');
    }
    $data['dotaz'] = quickReportPlaceholderReplace($data['dotaz']);
    try {
        (new QuickReportSqlGuard())->assertSingleReadStatement($data['dotaz']);
        dbReadOnly(static fn() => dbQuery($data['dotaz']));
    } catch (\Throwable $throwable) {
        throw new \LogicException(
            'Quick report dotaz je chybny: ' . $throwable->getMessage(),
            $throwable->getCode(),
            $throwable
        );
    }
}

/**
 * The form sends the query in base64 (see the script below): a security filter on the way (an antivirus web shield,
 * a corporate gateway) takes SQL like GROUP_CONCAT(… SEPARATOR …) in a POST body for an injection and cuts the request,
 * the browser then reports only a failed connection and nothing reaches the server log.
 */
function quickReportDecodeBase64Query(): void
{
    if ((string)post('dotazBase64') !== '1') {
        return;
    }
    foreach ($_POST as &$formData) {
        if (!is_array($formData) || !is_array($formData['dotaz'] ?? null)) {
            continue;
        }
        foreach ($formData['dotaz'] as &$query) {
            $decoded = base64_decode((string)$query, true);
            if ($decoded === false || !mb_check_encoding($decoded, 'UTF-8')) {
                die(json_encode(['error' => 'Quick report dotaz se nepodařilo přijmout, zkus ho uložit znovu']));
            }
            $query = $decoded;
        }
        unset($query);
    }
    unset($formData);
}

quickReportDecodeBase64Query();

$quickReportId = get('id');

if (post('smazatQuickReportId')) {
    $smazanyReportId = (int)post('smazatQuickReportId');
    $smazanyNazev    = dbOneCol(<<<'SQL'
SELECT nazev FROM reporty_quick WHERE id = $0
SQL, [$smazanyReportId]);
    if ($smazanyNazev === null) {
        // zpět na úpravu by to nešlo, ta smazaný report nenačte
        oznameniPresmeruj('Quick report nejde smazat, už neexistuje.', '../reporty', Chyba::CHYBA);
    }
    dbBegin();
    try {
        // log použití a práva reportu smaže cizí klíč (ON DELETE CASCADE)
        dbQuery(<<<'SQL'
DELETE FROM reporty WHERE skript = CONCAT('quick-', $0)
SQL, [$smazanyReportId]);
        dbQuery(<<<'SQL'
DELETE FROM reporty_quick WHERE id = $0
SQL, [$smazanyReportId]);
        dbCommit();
    } catch (\Throwable $throwable) {
        dbRollback();
        throw $throwable;
    }
    // oznámení se vypisuje jako HTML
    oznameniPresmeruj('Quick report „' . htmlspecialchars($smazanyNazev) . '“ je smazaný.', '../reporty');
}

$r = null;
$f = new DbFormGc('reporty_quick');
if ($quickReportId) {
    $r = dbOneLine('SELECT * FROM reporty_quick WHERE id = $1', [$quickReportId]);
    if (!$r) {
        // smazaný report, třeba z druhé záložky nebo po návratu zpět v prohlížeči
        $zprava = 'Quick report už neexistuje, nejspíš ho mezitím někdo smazal.';
        if (is_ajax()) {
            die(json_encode(['error' => $zprava]));
        }
        oznameniPresmeruj($zprava, '../reporty', Chyba::CHYBA);
    }
    $f->loadRow($r);
} else {
    $f->loadDefaults();
}
$saveResult = $f->processPost('quickReportValidation', false);
if ($saveResult) {
    $savedReportId = $quickReportId;
    if ($saveResult !== true) {
        $newReportId = $saveResult;
        dbQuery(<<<SQL
  INSERT INTO reporty (skript, nazev, format_xlsx, format_html, viditelny)
  VALUES (CONCAT('quick-', $1), (SELECT reporty_quick.nazev FROM reporty_quick WHERE reporty_quick.id = $1), 1, 1, 0)
SQL
            , [$newReportId],
        );
        $savedReportId = $newReportId;
    }
    if (is_ajax()) {
        oznameni('Uloženo', false);
        die(json_encode(['id' => $savedReportId]));
    }
    back('../reporty');
}
?>

<style>
    .dbForm textarea {
        width: 500px;
        font-family: monospace;
    }
</style>

<?= $f->full() ?>

<?php if ($r): ?>
    <div><br><a href="./reporty/quick?id=<?= (int)$r['id'] ?>">Vyzkoušet</a></div>

    <form method="post" class="mt-3"
          data-potvrzeni="<?= htmlspecialchars("Opravdu smazat quick report „{$r['nazev']}“? Smaže se i jeho historie použití a nejde to vrátit.") ?>"
          onsubmit="return confirm(this.dataset.potvrzeni)">
        <input type="hidden" name="smazatQuickReportId" value="<?= (int)$r['id'] ?>">
        <button type="submit"><i class="fa fa-trash" aria-hidden="true"></i> Smazat</button>
    </form>
<?php endif; ?>

<script>
    // vypntí kontroly pravopisu kvůli vkládání kódu
    $('.dbForm textarea').last().attr('spellcheck', 'false');

    // Dotaz jde na server v base64, viz quickReportDecodeBase64Query(). Zachycení na dokumentu běží před odesláním
    // formuláře z DbForm, to formulář serializuje hned, takže se textarea hned potom vrátí do původního stavu.
    document.addEventListener('submit', function (event) {
        const form = event.target;
        const queryTextarea = form.matches('.dbForm') ? form.querySelector('textarea[name]') : null;
        if (!queryTextarea) {
            return;
        }
        // řádky jako CRLF, stejně jako je posílá jQuery serialize() a formulář bez skriptu
        const utf8Bytes = new TextEncoder().encode(queryTextarea.value.replace(/\r?\n/g, '\r\n'));
        let binary = '';
        for (let offset = 0; offset < utf8Bytes.length; offset += 0x8000) {
            binary += String.fromCharCode.apply(null, utf8Bytes.subarray(offset, offset + 0x8000));
        }
        const encodedQuery = document.createElement('input');
        encodedQuery.type = 'hidden';
        encodedQuery.name = queryTextarea.name;
        encodedQuery.value = btoa(binary);
        const encodedFlag = document.createElement('input');
        encodedFlag.type = 'hidden';
        encodedFlag.name = 'dotazBase64';
        encodedFlag.value = '1';
        const textareaName = queryTextarea.name;
        queryTextarea.removeAttribute('name');
        form.append(encodedQuery, encodedFlag);
        setTimeout(function () {
            encodedQuery.remove();
            encodedFlag.remove();
            queryTextarea.name = textareaName;
        });
    }, true);
</script>
