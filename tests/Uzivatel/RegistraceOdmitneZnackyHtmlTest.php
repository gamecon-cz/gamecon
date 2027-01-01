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

    public function testDrivUlozenaHodnotaNebraniJineUprave(): void
    {
        dbQuery(<<<'SQL'
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, email1_uzivatele)
VALUES ($0, 'Ada <3', 'test-ada@example.invalid')
SQL, [9871]);

        \Uzivatel::zId(9871)->uprav([
            Sql::LOGIN_UZIVATELE => 'Ada <3',
            Sql::JMENO_UZIVATELE => 'Ada',
        ]);

        self::assertSame('Ada', dbOneCol('SELECT jmeno_uzivatele FROM uzivatele_hodnoty WHERE id_uzivatele = 9871'));
    }
}
