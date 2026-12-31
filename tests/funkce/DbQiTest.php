<?php

declare(strict_types=1);

namespace Gamecon\Tests\funkce;

use Gamecon\Tests\Db\AbstractTestDb;

class DbQiTest extends AbstractTestDb
{
    public function testZpetnyApostrofZustaneSoucastiNazvu(): void
    {
        self::assertSame('`nazev`', dbQi('nazev'));
        self::assertSame('`a`` = 1, ``b`', dbQi('a` = 1, `b'));

        $radek = dbOneLine('SELECT 1 AS ' . dbQi('a` , 2 AS `b'));

        self::assertSame(['a` , 2 AS `b'], array_keys($radek));
    }
}
