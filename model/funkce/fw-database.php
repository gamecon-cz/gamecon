<?php

/**
 * Global variables used by certain functions
 * not all of them, see also dbConnect()
 */
global $dbTransactionDepth;
$dbTransactionDepth = 0;
global $dbJenProCteni;
$dbJenProCteni = false;

/**
 * Load one column into array in $id => $value manner
 */
function dbArrayCol(
    $q,
    $param = null,
    mysqli $mysqli = null,
) {
    $a = dbQueryS($q, $param, $mysqli);
    $o = [];
    while ($r = mysqli_fetch_row($a)) {
        $o[$r[0]] = $r[1];
    }

    return $o;
}

/**
 * Begins transaction
 */
function dbBegin()
{
    if (!isset($GLOBALS['dbTransactionDepth']) || $GLOBALS['dbTransactionDepth'] < 0) {
        $GLOBALS['dbTransactionDepth'] = 0;
    }
    if ($GLOBALS['dbTransactionDepth'] == 0) {
        dbQuery('BEGIN');
    } else {
        dbQuery('SAVEPOINT nesttrans' . $GLOBALS['dbTransactionDepth']);
    }
    $GLOBALS['dbTransactionDepth']++;
}

/**
 * Commits transaction
 */
function dbCommit()
{
    if (!isset($GLOBALS['dbTransactionDepth'])) {
        $GLOBALS['dbTransactionDepth'] = 0;
    }
    if ($GLOBALS['dbTransactionDepth'] <= 0) {
        throw new Exception('nothing to commit');
    }
    if ($GLOBALS['dbTransactionDepth'] == 1) {
        dbQuery('COMMIT');
    } else {
        try {
            dbQuery('RELEASE SAVEPOINT nesttrans' . ($GLOBALS['dbTransactionDepth'] - 1));
        } catch (\Throwable $e) {
            // If savepoint doesn't exist, do a full commit and reset depth
            if (str_contains($e->getMessage(), 'SAVEPOINT') && str_contains($e->getMessage(), 'does not exist')) {
                dbQuery('COMMIT'); // just to be sure (executing COMMIT even if there is nothing to commit is safe); missing SAVEPOINT mostly means that an implicit COMMIT happened on CREATE / ALTER / DROP
                $GLOBALS['dbTransactionDepth'] = 0;
                return;
            }
            throw $e;
        }
    }
    $GLOBALS['dbTransactionDepth']--;
}

/**
 * Commits transaction
 */
function dbRollback()
{
    if (!isset($GLOBALS['dbTransactionDepth'])) {
        $GLOBALS['dbTransactionDepth'] = 0;
    }
    if ($GLOBALS['dbTransactionDepth'] <= 0) {
        return;
    }
    if ($GLOBALS['dbTransactionDepth'] == 1) {
        dbQuery('ROLLBACK');
    } else {
        try {
            dbQuery('ROLLBACK TO SAVEPOINT nesttrans' . ($GLOBALS['dbTransactionDepth'] - 1));
        } catch (\Throwable $e) {
            // If savepoint doesn't exist, do a full rollback and reset depth
            if (str_contains($e->getMessage(), 'SAVEPOINT') && str_contains($e->getMessage(), 'does not exist')) {
                dbQuery('ROLLBACK');
                $GLOBALS['dbTransactionDepth'] = 0;
                return;
            }
            throw $e;
        }
    }
    $GLOBALS['dbTransactionDepth']--;
}

/**
 * Logs in as DB_READONLY_USER, SELECT only on ostra, beta, previews and in tests (writes fail with 1142);
 * locally it is the full-rights user and the read-only session refuses writes instead (1792).
 * Never set this on the persistent connection: it serves the rest of the request, and
 * unless mysqli resets it on reuse (a build option), the following requests too.
 * @throws ConnectionException
 * @throws DbException
 */
function dbConnectReadOnly(
    bool $selectDb = true,
    int  $rocnik = ROCNIK,
): mysqli {
    $spojeniJenProCteni = _dbConnect(
        DB_SERV,
        DB_READONLY_USER,
        DB_READONLY_PASS,
        defined('DB_PORT')
            ? DB_PORT
            : null,
        $selectDb
            ? DB_NAME
            : null,
        false,
    );
    try {
        // without the systemove_nastaveni sync of _nastavRocnikDoSpojeni(), a write the persistent connection already did
        dbQuery('SET @rocnik = $0', $rocnik, $spojeniJenProCteni);
        dbQuery('SET SESSION TRANSACTION READ ONLY', null, $spojeniJenProCteni);
    } catch (Throwable $throwable) {
        mysqli_close($spojeniJenProCteni);
        throw $throwable;
    }

    return $spojeniJenProCteni;
}

/**
 * For the rest of the request, including any reconnect. The persistent connection is left untouched.
 */
function dbSwitchToReadOnlyConnection(): void
{
    global $spojeni, $dbJenProCteni, $dbTransactionDepth;
    $dbJenProCteni      = true;
    $spojeni            = null;
    $dbTransactionDepth = 0;
}

/**
 * The callback must run its queries itself; a lazily evaluated result (Report, generator)
 * would run them after this, on the writable connection.
 * @template T
 * @param callable(): T $callback
 * @return T
 * @throws DbException
 */
function dbReadOnly(
    callable $callback,
): mixed {
    global $spojeni, $dbJenProCteni, $dbTransactionDepth;
    if ($dbJenProCteni) {
        return $callback();
    }
    $puvodniSpojeni     = $spojeni;
    $puvodniHloubka     = $dbTransactionDepth;
    dbSwitchToReadOnlyConnection();
    try {
        return $callback();
    } finally {
        dbClose();
        $spojeni            = $puvodniSpojeni;
        $dbJenProCteni      = false;
        $dbTransactionDepth = $puvodniHloubka;
    }
}

function dbConnectTemporary(
    bool                  $selectDb = true,
    int                   $rocnik = ROCNIK,
    mysqli | null | false $stareSpojeni = null,
): \mysqli {
    global $dbJenProCteni;
    if ($dbJenProCteni) {
        return dbConnectReadOnly($selectDb, $rocnik);
    }
    $noveSpojeni = _dbConnect(
        DB_SERV,
        DB_USER,
        DB_PASS,
        defined('DB_PORT')
            ? DB_PORT
            : null,
        $selectDb
            ? DB_NAME
            : null,
        false,
    );
    if ($noveSpojeni && $stareSpojeni !== $noveSpojeni) {
        _nastavRocnikDoSpojeni($rocnik, $noveSpojeni, $selectDb);
    }
    if (!$noveSpojeni->query('SET NAMES utf8mb4 COLLATE utf8mb4_czech_ci')) {
        throw new DbException('Failed to set charset utf8mb4 to db connection.');
    }

    return $noveSpojeni;
}

/**
 * @throws ConnectionException
 */
function dbConnect(
    $selectDb = true,
    bool $reconnect = false,
    int $rocnik = ROCNIK,
): \mysqli {
    if ($reconnect) {
        dbClose();
    }

    global $spojeni, $dbJenProCteni;

    if ($spojeni instanceof mysqli) {
        return $spojeni;
    }

    if ($dbJenProCteni) {
        $spojeni = dbConnectReadOnly($selectDb, $rocnik);

        return $spojeni;
    }

    $stareSpojeni = $spojeni;
    try {
        $noveSpojeni = _dbConnect(
            DB_SERV,
            DB_USER,
            DB_PASS,
            defined('DB_PORT')
                ? DB_PORT
                : null,
            $selectDb
                ? DB_NAME
                : null,
        );
    } catch (Throwable $throwable) {
        $spojeni = null; // aby bylo možné zachytit exception a zkusit spojení znovu
        throw $throwable;
    }
    if ($noveSpojeni && $stareSpojeni !== $noveSpojeni) {
        _nastavRocnikDoSpojeni($rocnik, $noveSpojeni, $selectDb);
    }
    $spojeni = $noveSpojeni;

    return $noveSpojeni;
}

function _nastavRocnikDoSpojeni(
    int    $rocnik,
    mysqli $spojeni,
    bool   $databaseSelected,
) {
    dbQuery('SET @rocnik = IF(@rocnik IS NOT NULL, @rocnik, $0)', $rocnik, $spojeni);
    if ($databaseSelected) {
        try {
            // pro SQL view, který nesnese variable
            dbQuery("UPDATE systemove_nastaveni SET hodnota = $0 WHERE klic = 'ROCNIK' AND hodnota != $0", $rocnik, $spojeni);
        } catch (Throwable $throwable) {
            if ($throwable->getCode() !== 1146) {
                throw $throwable;
            } // else tabulka systemove_nastaveni zatím neexistuje
        }
    }
}

function dbClose()
{
    global $spojeni;

    if ($spojeni) {
        mysqli_close($spojeni);
    }
    $spojeni = null;
}

/**
 * @param bool $selectDb if database should be selected on connect or not
 * @throws ConnectionException
 */
function dbConnectForAlterStructure(
    $selectDb = true,
) {
    return _dbConnect(
        DB_SERV,
        DBM_USER,
        DBM_PASS,
        defined('DB_PORT')
            ? constant('DB_PORT')
            : null,
        $selectDb
            ? DB_NAME
            : null,
    );
}

function dbConnectionAnonymDb(): mysqli
{
    $connection = _dbConnect(
        DB_ANONYM_SERV,
        DB_ANONYM_USER,
        DB_ANONYM_PASS,
        defined('DB_ANONYM_PORT')
            ? (int)DB_ANONYM_PORT
            : null,
        null,
    );
    $dbAnonym   = DB_ANONYM_NAME;
    $result     = mysqli_query(
        $connection,
        <<<SQL
            SHOW DATABASES LIKE '$dbAnonym'
        SQL,
    );
    $exists     = mysqli_fetch_column($result);
    if ($exists) {
        mysqli_query(
            $connection,
            <<<SQL
            USE `$dbAnonym`
        SQL,
        );
    }

    return $connection;
}

/**
 * @throws ConnectionException
 */
function _dbConnect(
    string  $dbServer,
    string  $dbUser,
    string  $dbPass,
    ?int    $dbPort,
    ?string $dbName,
    bool    $persistent = true,
): mysqli {
    try {
        // persistent connection
        $spojeni = @mysqli_connect(
            $persistent
                ? "p:$dbServer"
                : $dbServer,
            $dbUser,
            $dbPass,
            $dbName ?? '',
            $dbPort,
        );
        if ($spojeni) {
            dbDisconnectOnShutdown($spojeni);
        }
    } catch (\Throwable $throwable) {
        throw new ConnectionException(
            sprintf(
                "Failed to connect to the %s, error: '%s'",
                $dbName
                    ? "database '$dbName'"
                    : 'SQL server',
                $throwable->getMessage(),
            ),
            $throwable->getCode(),
            $throwable,
        );
    }
    if (!$spojeni) {
        throw new ConnectionException('Failed to connect to the database, error: "' . mysqli_connect_error() . '".');
    }
    if (!$spojeni->query('SET NAMES utf8mb4 COLLATE utf8mb4_czech_ci')) {
        throw new DbException('Failed to set charset utf8mb4 to db connection.');
    }
    dbQuery('SET SESSION group_concat_max_len = 65536', null, $spojeni);

    return $spojeni;
}

function dbDisconnectOnShutdown(
    mysqli $spojeni,
) {
    global $vsechnaSpojeni;
    if (!$vsechnaSpojeni) {
        $vsechnaSpojeni = [];
    }
    $vsechnaSpojeni[] = $spojeni;

    register_shutdown_function(static function () use
    (
        $spojeni,
    ) {
        if ($spojeni) {
            try {
                mysqli_close($spojeni);
            } catch (\Throwable) {
            }
        }
    });
}

/**
 * Deletes from $table where all $whereArray column => value conditions are met
 */
function dbDelete(
    $table,
    $whereArray,
) {
    $where = [];
    foreach ($whereArray as $col => $val) {
        $where[] = dbQi($col) . ' = ' . dbQv($val);
    }
    if (!$where) throw new Exception('DELETE … WHERE caluse must not be empty');
    dbQuery('DELETE FROM ' . dbQi($table) . ' WHERE ' . implode(' AND ', $where));
}

/**
 * Returns 2D array with table structure description
 */
function dbDescribe(
    $table,
) {
    $a   = dbQuery('show full columns from ' . dbQi($table));
    $out = [];
    while ($r = mysqli_fetch_assoc($a)) {
        $out[] = $r;
    }

    return $out;
}

/**
 * Returns time spent in database
 */
function dbExecTime()
{
    return $GLOBALS['dbExecTime'] ?? 0.0;
}

function throwDbException(
    $spojeni = null,
) {
    $type    = dbGetExceptionType($spojeni);
    $message = dbGetExceptionMessage($spojeni);
    throw new $type($message);
}

/**
 * Returns instance of concrete DbException based on error message
 */
function dbGetExceptionType(
    $spojeni = null,
) {
    if (mysqli_errno($spojeni ?? $GLOBALS['spojeni']) === 1062) {
        return DbDuplicateEntryException::class;
    }

    return DbException::class;
}

function dbCreateExceptionFromMysqliException(
    mysqli_sql_exception $mysqliException,
): DbException | DbDuplicateEntryException {
    $exceptionClass = match ($mysqliException->getCode()) {
        1062    => DbDuplicateEntryException::class,
        1927    => DbConnectionKilledException::class,
        2006    => MysqlServerHasGoneAwayException::class,
        default => DbException::class,
    };

    return new $exceptionClass($mysqliException->getMessage(), $mysqliException->getCode(), $mysqliException);
}

/**
 * Returns instance of concrete DbException based on error message
 */
function dbGetExceptionMessage(
    $spojeni = null,
): string {
    return mysqli_error($spojeni ?? $GLOBALS['spojeni']);
}

/**
 * Inserts values from $valArray as (column => value) into $table
 * @throws DbDuplicateEntryException
 * @throws DbException
 */
function dbInsert(
    string $table,
    array  $valArray,
    bool   $ignore = false,
): void {
    $sloupce = '';
    $hodnoty = '';
    foreach ($valArray as $sloupec => $hodnota) {
        $sloupce .= dbQi($sloupec) . ',';
        $hodnoty .= dbQv($hodnota) . ',';
    }
    $sloupce   = substr($sloupce, 0, -1); //useknutí přebytečné čárky na konci
    $hodnoty   = substr($hodnoty, 0, -1);
    $ignoreSql = $ignore
        ? 'IGNORE'
        : '';
    $q         = "INSERT $ignoreSql INTO $table ($sloupce) VALUES ($hodnoty)";
    dbQuery($q);
}

/**
 * @param string $query
 * @throws DbDuplicateEntryException
 * @throws DbException
 * @internal
 */
function _dbMysqliQuery(
    string $query,
    ?mysqli $mysqli = null,
): bool | mysqli_result {
    try {
        if (!$r = mysqli_query($mysqli ?? dbConnect(), $query)) {
            $type = dbGetExceptionType();
            throw new $type();
        }

        return $r;
    } catch (mysqli_sql_exception $mysqliException) {
        throw dbCreateExceptionFromMysqliException($mysqliException);
    }
}

/**
 * @param string $table
 * @param array $valArray
 * @throws DbException
 */
function dbInsertIgnore(
    string $table,
    array  $valArray,
): void {
    dbInsert(table: $table, valArray: $valArray, ignore: true);
}

/**
 * @param string $tableName
 * @return string[][]
 * @throws DbException
 */
function getTableUniqueKeysColumns(
    string $tableName,
): array {
    static $primaryKeysColumns = [];
    if (!isset($primaryKeysColumns[$tableName])) {
        $uniqueKeysDetails = dbFetchAll(<<<SQL
SHOW INDEXES FROM `$tableName`
WHERE `Non_unique` = 0
SQL,
        );
        foreach ($uniqueKeysDetails as $uniqueKeyDetails) {
            // index can be combined from multiple columns
            $keyName                                    = $uniqueKeyDetails['Key_name'];
            $columnName                                 = $uniqueKeyDetails['Column_name'];
            $primaryKeysColumns[$tableName][$keyName][] = $columnName;
        }
    }

    return $primaryKeysColumns[$tableName];
}

/**
 * Return last AUTO INCREMENT value
 */
function dbInsertId(
    bool $strict = true,
) {
    global $dbLastQ;
    $id = mysqli_insert_id($GLOBALS['spojeni']);
    if ($strict && (!is_int($id) || $id == 0)) {
        throw new DbException("No last id. Last known query was '{$dbLastQ}'");
    }

    return $id;
}

function dbRecordExists(
    string $table,
    array  $values,
): bool {
    $sqlValuesArray = [];
    foreach ($values as $column => $value) {
        if ($value === null)
        {
            $sqlValuesArray[] = dbQi($column) . " IS NULL";
        } else
        {
            $sqlValuesArray[] = dbQi($column) . '=' . dbQv($value);
        }
    }
    $sqlValues = implode(' AND ', $sqlValuesArray);

    return (bool)dbFetchSingle(<<<SQL
SELECT EXISTS(SELECT * FROM $table WHERE $sqlValues)
SQL,
    );
}

/**
 * Insert with actualisation
 * @return mysqli|bool
 * @throws DbException
 * @see dbInsert
 */
function dbInsertUpdate(
    string $table,
           $valArray,
) {
    $uniqueKeysColumns = getTableUniqueKeysColumns($table);
    if ($uniqueKeysColumns) {
        $completeUniqueKeyValues = [];
        foreach ($uniqueKeysColumns as $uniqueKeyColumns) {
            $uniqueKeyValues = array_intersect_key($valArray, array_fill_keys($uniqueKeyColumns, true));
            if (count($uniqueKeyValues) == count($uniqueKeyColumns)) {
                $completeUniqueKeyValues = array_merge($completeUniqueKeyValues, $uniqueKeyValues); // values for unique key are complete
            }
        }
        if ($completeUniqueKeyValues) {
            $query = dbUpdate($table, $valArray, $completeUniqueKeyValues);
            if (dbAffectedOrNumRows($query) > 0) {
                return $query;
            }
            if (dbRecordExists($table, $completeUniqueKeyValues)) {
                return $query; // no change
            }
        }
    }

    $update  = 'INSERT INTO ' . $table . ' SET ';
    $dupl    = ' ON DUPLICATE KEY UPDATE ';
    $sqlVals = [];
    foreach ($valArray as $key => $val) {
        $sqlVals[] = dbQi($key) . '=' . dbQv($val);
    }
    $vals = implode(',', $sqlVals);
    $q    = $update . $vals . $dupl . $vals;

    return dbQuery($q);
}

/**
 * Return last query
 */
function dbLastQ()
{
    global $dbLastQ;

    return $dbLastQ;
}

/**
 * If this is used as value in update then column value will be not changed.
 */
function dbNoChange()
{
    return new DbNoChange;
}

/**
 * Returns current time in databse compatible datetime format
 * @todo what about changing to 'now' (because of transactions and stuff)
 */
function dbNow(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Returns number of queries on this connection
 */
function dbNumQ(): int
{
    return (int)($GLOBALS['dbNumQ'] ?? 0);
}

/**
 * Returns number of queries on this connection
 * @return array<string, array{microtime: float, count: int}>
 */
function dbQueries(): array
{
    return (array)($GLOBALS['dbQueries'] ?? []);
}

/**
 * @param $query
 * @return int
 * @throws Exception
 * @deprecated
 * use @see dbAffectedOrNumRows instead
 */
function dbNumRows(
    $query,
): int {
    return dbAffectedOrNumRows($query);
}

/**
 * @return int of rows affected / returned by query
 * @throws Exception
 */
function dbAffectedOrNumRows(
    $query,
): int {
    if ($query === true) {
        // result of mysqli_query INSERT / UPDATE / DELETE
        return $GLOBALS['dbAffectedRows'] ?? 0;
    }
    if ($query instanceof mysqli_result) {
        // result of mysqli_query SELECT
        return $query->num_rows ?? 0;
    }
    throw new Exception('query failed or returned unexpected type');
}

/**
 * Expects one column in select. Returns array of selected values.
 */
function dbOneArray(
    $q,
    $p = null,
): array {
    $o = dbQuery($q, $p);
    $a = [];
    while (list($v) = mysqli_fetch_row($o)) {
        $a[] = $v;
    }

    return $a;
}

/**
 * For selecting single-line one column value
 * @return scalar|null
 */
function dbOneCol(
    $q,
    array $p = null,
    ?mysqli $mysqli = null,
) {
    $a = dbOneLine($q, $p, $mysqli);

    return $a
        ? current($a)
        : null;
}

/**
 * Expects one column in select, returns array structured like: col value => true.
 */
function dbOneIndex(
    $q,
    $p = null,
): array {
    $o = dbQuery($q, $p);
    $a = [];
    while (list($v) = mysqli_fetch_row($o)) {
        $a[$v] = true;
    }

    return $a;
}

/**
 * Intended for selecting single lines from whatever. If no line found, returns
 * false, otherwise returns associative array with one line. If multiple lines
 * found, causes crash.
 */
function dbOneLine(
    $q,
    $p = null,
    ?mysqli $mysqli = null,
): array {
    $r = dbQueryS($q, $p, $mysqli);
    if (mysqli_num_rows($r) > 1) {
        throw new RuntimeException('Multiple lines matched on query ' . $q);
    }
    if (mysqli_num_rows($r) < 1) {
        return [];
    }

    return mysqli_fetch_assoc($r)
        ?: [];
}

function dbFetchRow(
    string $query,
    array  $params = [],
    mysqli $mysqli = null,
): array {
    return dbOneLine($query, $params, $mysqli);
}

/**
 * @param string $query
 * @param array $params
 * @param mysqli|null $mysqli
 * @return array<int, array<string, string>> rows with items indexed by column names
 * @throws DbException
 */
function dbFetchAll(
    string $query,
    array  $params = [],
    mysqli $mysqli = null,
): array {
    $result        = dbQuery($query, $params, $mysqli);
    $resultAsArray = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $resultAsArray[] = $row;
    }

    return $resultAsArray;
}

/**
 * @return array<int, string|int|null> single column values
 */
function dbFetchColumn(
    string $query,
    array  $params = [],
    mysqli $connection = null,
): array {
    $result       = dbQuery($query, $params, $connection);
    $columnValues = [];
    while ($row = mysqli_fetch_array($result, MYSQLI_NUM)) {
        $columnValues[] = reset($row);
    }

    return $columnValues;
}

function dbFetchPairs(
    string $query,
    array  $params = [],
    mysqli $connection = null,
): array {
    $result = dbQuery($query, $params, $connection);
    $pairs  = [];
    while ($row = mysqli_fetch_array($result)) {
        $pairs[$row[0]] = $row[1];
    }

    return $pairs;
}

/**
 * @return scalar|null
 */
function dbFetchSingle(
    string $query,
    array  $params = [],
): float | bool | int | string | null {
    $result = dbQuery($query, $params);
    $row    = mysqli_fetch_array($result);
    if (!$row) {
        return null;
    }

    return reset($row);
}

/**
 * Executes arbitrary query on database
 * strings $1, $2, ... are replaced with values from $param
 * when $0 exists in, first $params maps to it, otherwise it maps to $1 etc...
 * @return bool|mysqli_result
 * @throws DbException|DbDuplicateEntryException
 */
function dbQuery(
    string $q,
           $param = null,
    mysqli $mysqli = null,
): bool | mysqli_result {
    if ($param) {
        return dbQueryS($q, (array)$param, $mysqli);
    }
    global $dbQueries, $dbLastQ, $dbNumQ, $dbExecTime;
    $dbQueries ??= [];
    $mysqli    ??= dbConnect();
    $dbLastQ   = $q;
    $start     = microtime(true);
    $r         = _dbMysqliQuery($q, $mysqli);
    // raději si to hned odložíme, protože opakovaný dotaz na mysqli->affected_rows vede k tomu, že první dotaz vrátí správnou hodnotu, ale druhý už -1 ("disk se automaticky zničí po přečtení za pět, čtyři, tři...")
    $wasDataAffecting           = $r === true; // INSERT, DELETE, UPDATE
    $GLOBALS['dbAffectedRows']  = $wasDataAffecting
        ? $mysqli->affected_rows
        : mysqli_affected_rows($mysqli);
    $end                        = microtime(true);
    $dbQueries[$q]              ??= [
        'microtime' => 0.0,
        'count'     => 0,
    ];
    $dbQueries[$q]['microtime'] += $end - $start;
    $dbQueries[$q]['count']++;
    $dbNumQ++;
    $dbExecTime += $end - $start;

    return $r;
}

/**
 * Dotaz s nahrazováním jmen proměnných, pokud je nastaveno pole, tak jen z
 * pole ve forme $0 $1 atd resp $index
 */
function dbQueryS(
    string $q,
    array  $pole = null,
    mysqli $mysqli = null,
): mysqli_result | bool {
    if (!$pole) {
        return dbQuery($q, null, $mysqli);
    }

    return dbQuery(
        q: dbQueryAssemble($q, $pole, $mysqli),
        mysqli: $mysqli,
    );
}

/**
 * Assembles a database query by replacing placeholders with escaped values.
 *
 * Supports two types of placeholders:
 * - ? (question mark): Sequential placeholders, replaced in order (0, 1, 2, ...)
 * - $N (dollar-sign numeric): Explicit index placeholders ($0, $1, $2, ...)
 *
 * Examples:
 *   dbQueryAssemble('SELECT * FROM users WHERE id = ?', [123])
 *   dbQueryAssemble('SELECT * FROM users WHERE id = ? AND name = ?', [123, 'John'])
 *   dbQueryAssemble('SELECT * FROM users WHERE id = $0', [123])
 *   dbQueryAssemble('UPDATE users SET name = $1 WHERE id = $0', [123, 'John'])
 *
 * Mixing placeholders:
 *   dbQueryAssemble('SELECT * FROM users WHERE id = ? AND status = $1', [123, 'active'])
 *   // ? consumes index 0, $1 refers to index 1
 *
 * @param string $q Query with placeholders
 * @param array $pole Parameter values
 * @param mysqli|null $mysqli Database connection for escaping
 * @return string Assembled query with values escaped
 * @throws DbException If not enough parameters provided
 */
function dbQueryAssemble(
    string $q,
    array  $pole,
    mysqli $mysqli = null,
): string {
    // Phase 1: Replace ? placeholders sequentially
    $consumedParams = 0;
    $q = preg_replace_callback(
        '~\?~',
        function($matches) use ($pole, &$consumedParams, $mysqli) {
            if ($consumedParams >= count($pole)) {
                throw new DbException(
                    "Not enough parameters: query has more ? placeholders than provided parameters"
                );
            }
            $value = dbQv($pole[$consumedParams], $mysqli);
            $consumedParams++;
            return $value;
        },
        $q
    );

    // Phase 2: Replace $N placeholders (existing logic)
    $delta = array_key_exists(0, $pole) && !str_contains($q, '$0')
        ? -1
        : 0; // povolení číslování $1, $2, $3...

    return preg_replace_callback(
        '~\$(?<cislo_parametru>\d+)~',
        static function (
            array $matches,
        ) use
        (
            $pole,
            $delta,
            $mysqli,
            $consumedParams,
        ) {
            $paramIndex = $matches['cislo_parametru'] + $delta;

            // When mixing placeholders, $N refers to params AFTER consumed ones
            if ($consumedParams > 0) {
                $paramIndex += $consumedParams;
            }

            if (!array_key_exists($paramIndex, $pole)) {
                throw new DbException(
                    "Parameter \${$matches['cislo_parametru']} (index $paramIndex) not found in provided parameters"
                );
            }
            return dbQv($pole[$paramIndex], $mysqli);
        },
        $q,
    );
}

/**
 * Quotes array to be used in IN(1,2,3..N) queries
 * @example 'something IN('.dbQa($array).')'
 */
function dbQa(
    array $array,
    ?mysqli $mysqli = null,
): string {
    if ($array === []) {
        return 'NULL';
    }
    $out = [];
    foreach ($array as $value) {
        $out[] = dbQv($value, $mysqli);
    }

    return implode(',', $out);
}

function dbEnumValue(UnitEnum $enum): int|string
{
    if (! $enum instanceof BackedEnum) {
        throw new InvalidArgumentException(sprintf('Enum %s has no value, so it cannot be a query parameter.', $enum::class));
    }

    return $enum->value;
}

/**
 * Quotes input values for DB. Nulls are passed as real NULLs, other values as
 * strings. Quotes $val as value
 */
function dbQv(
    $val,
    ?mysqli $mysqli = null,
): string {
    if (is_array($val)) {
        return dbQa($val, $mysqli);
    }
    if ($val === null) {
        return 'NULL';
    }
    // Before the type checks: a numeric enum has to come out as a number, as `LIMIT "1"` is a syntax error.
    if ($val instanceof UnitEnum) {
        $val = dbEnumValue($val);
    }
    if (is_int($val) || (is_numeric($val) && (string)(int)$val === $val)) {
        return $val;
    }
    if ($val instanceof DateTimeInterface) {
        return '"' . $val->format('Y-m-d H:i:s') . '"';
    }

    return '"' . mysqli_real_escape_string($mysqli ?? dbConnect(), $val) . '"';
}

function dbQRaw(
    $val,
): string {
    if (is_array($val)) {
        throw new LogicException(sprintf('Can not raw escape %s', var_export($val, true)));
    }
    if ($val === null) {
        return 'NULL';
    }
    if ($val instanceof UnitEnum) {
        $val = dbEnumValue($val);
    }
    if (is_int($val) || (is_numeric($val) && (string)(int)$val === $val)) {
        return $val;
    }
    if ($val instanceof DateTimeInterface) {
        return $val->format('Y-m-d H:i:s');
    }

    return mysqli_real_escape_string(dbConnect(), $val);
}

/**
 * Quotes $val as identifier
 */
function dbQi(
    $val,
) {
    // string escaping leaves backticks as they are, an identifier has to double them
    return '`' . str_replace('`', '``', (string) $val) . '`';
}

/**
 * Executes update on table $table using associtive array $vals as column=>value
 * pairs and $where as column=>value AND column=>value ... where clause
 * @return bool|mysqli
 */
function dbUpdate(
    string $table,
    array  $vals,
    array  $where,
) {
    if ($vals === []) {
        return null;
    }
    $setArray = [];
    foreach ($vals as $key => $val) {
        if ($val instanceof DbNoChange) {
            continue;
        }
        $setArray[] = dbQi($key) . '=' . dbQv($val);
    }
    if (!$setArray) {
        return null;
    }
    $q = 'UPDATE ' . dbQi($table) . " SET \n" . implode(',', $setArray);

    $whereArray = [];
    foreach ($where as $k => $v) {
        $whereArray[] = dbQi($k) . '=' . dbQv($v);
    }
    if ($whereArray) {
        $q .= ' WHERE ' . implode("\n\tAND ", $whereArray);
    }
    $r = dbQuery($q);
    if (!$r) {
        $type = dbGetExceptionType();
        throw new $type();
    }

    return $r;
}

/**
 * @return array<string>
 */
function dbParseUsedTables(
    string $query,
): array {
    /**
     * https://dev.mysql.com/doc/refman/8.4/en/identifiers.html
     *
     * Pozn.: `(?:\(\s*)*` přeskočí libovolný počet otevíracích závorek, které
     * MariaDB přidává před závorkovaný JOIN ve `from (…)` definicích view. Pro
     * tři a víc tabulek je join zanořený do více závorek (`from ((a join b) join c)`),
     * takže by jediná `\(?` první tabulku za `from ((` vynechala. Negative lookahead
     * `(?!SELECT\b|VALUES\b)` zajistí, že u odvozené tabulky `FROM (SELECT …)`
     * nezachytíme klíčové slovo místo tabulky. Volitelná `db.`-část
     * (`(?:`?…`?\s*\.\s*)?`) zahodí kvalifikaci jménem databáze, takže se
     * zachytí skutečný název tabulky, ne jméno DB.
     */
    preg_match_all('~(?:FROM|JOIN|INTO)\s+(?:\(\s*)*(?!SELECT\b|VALUES\b)(?:`?[a-zA-Z0-9$_]+`?\s*\.\s*)?`?([a-zA-Z0-9$_]+)~i', $query, $matches);

    return array_unique($matches[1]);
}

class ConnectionException extends DbException
{

}

/**
 * Exception thrown when error is generated by database
 */
class DbException extends RuntimeException
{

    public function __construct(
        $message = null,
        int $code = null,
        Throwable $previous = null,
    ) {
        parent::__construct(
            $message ?? (mysqli_error($GLOBALS['spojeni']) . ' caused by ' . $GLOBALS['dbLastQ']),
            $code ?? mysqli_errno($GLOBALS['spojeni']),
            $previous,
        );
    }

}

class DbDuplicateEntryException extends DbException
{

    private $key;

    public function __construct(
        $message = null,
        int $code = null,
        Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
        preg_match("@Duplicate entry '([^']*)' for key '([^']+)'@", $this->message, $m);
        $this->key = $m[2] ?? '';
    }

    public function key(): string
    {
        return $this->key;
    }

}

class DbConnectionKilledException extends DbException
{
}

class MysqlServerHasGoneAwayException extends DbException
{
}

class DbNoChange
{
}
