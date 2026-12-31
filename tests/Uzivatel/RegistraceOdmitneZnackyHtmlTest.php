<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\SqlStruktura\UzivateleHodnotySqlStruktura as Sql;

class RegistraceOdmitneZnackyHtmlTest extends AbstractTestDb
{
    public function testPrezdivkaSeZnackouHtmlNeprojde(): void
    {
        try {
            \Uzivatel::registruj([
                Sql::LOGIN_UZIVATELE => '<b>test</b>',
            ]);
            self::fail('Registrace se značkou HTML v přezdívce měla selhat');
        } catch (\Chyby $chyby) {
            self::assertSame('znaky < a > tu nejsou povolené', $chyby->klic(Sql::LOGIN_UZIVATELE));
        }
    }
}
