<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Uzivatel;

use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\Finance;
use Gamecon\Uzivatel\UzavreniFinanciRocniku;

/**
 * Zůstatek z předchozích ročníků je s haléři (platby v eurech), uzavření financí ho nesmí zaokrouhlit na koruny.
 */
class UzavreniFinanciRocnikuTest extends AbstractTestDb
{
    private const int ID_UZIVATELE = 5_221;
    private const int ID_UZIVATELE_S_PLATBAMI = 5_222;

    protected static function getSetUpBeforeClassInitQueries(): array
    {
        $rocnik = ROCNIK;
        $idUzivateleSPlatbami = self::ID_UZIVATELE_S_PLATBAMI;

        return [
            self::uzivatelQuery(self::ID_UZIVATELE),
            self::uzivatelQuery($idUzivateleSPlatbami),
            // 0.1 + 0.2 jako float dá 0.30000000000000004
            <<<SQL
INSERT INTO platby (id_uzivatele, castka, rok, provedl, provedeno)
VALUES ({$idUzivateleSPlatbami}, 0.10, {$rocnik}, 1, NOW()),
       ({$idUzivateleSPlatbami}, 0.20, {$rocnik}, 1, NOW())
SQL,
        ];
    }

    private static function uzivatelQuery(int $idUzivatele): string
    {
        return <<<SQL
INSERT INTO uzivatele_hodnoty
SET id_uzivatele = {$idUzivatele},
    login_uzivatele = 'uzavreni_financi_{$idUzivatele}',
    jmeno_uzivatele = 'Uzávěrka',
    prijmeni_uzivatele = 'Haléřová',
    email1_uzivatele = 'uzavreni.financi.{$idUzivatele}@example.org',
    zustatek = -25.61
SQL;
    }

    /**
     * @test
     */
    public function zustatekSHaleriSeUloziANactePresne(): void
    {
        self::assertSame(
            '-25.61',
            dbOneCol('SELECT zustatek FROM uzivatele_hodnoty WHERE id_uzivatele = $0', [self::ID_UZIVATELE]),
        );
        self::assertSame(-25.61, \Uzivatel::zIdUrcite(self::ID_UZIVATELE)->finance()->zustatekZPredchozichRocniku());
    }

    /**
     * @test
     */
    public function uzavreniZapiseZustatekSHaleri(): void
    {
        $sql = (new UzavreniFinanciRocniku())->sestavUpdateUzivatele(\Uzivatel::zIdUrcite(self::ID_UZIVATELE));

        self::assertStringContainsString(
            'SET zustatek=-25.61 /* původní zůstatek z předchozích ročníků -25.61 */,',
            $sql,
        );

        dbQuery($sql);
        self::assertSame(
            '-25.61',
            dbOneCol('SELECT zustatek FROM uzivatele_hodnoty WHERE id_uzivatele = $0', [self::ID_UZIVATELE]),
        );
    }

    /**
     * @test
     */
    public function uzavreniPrictePlatbyBezZbytkuPlovouciCarky(): void
    {
        $uzivatel = \Uzivatel::zIdUrcite(self::ID_UZIVATELE_S_PLATBAMI);
        $sql = (new UzavreniFinanciRocniku())->sestavUpdateUzivatele($uzivatel);

        self::assertStringContainsString('SET zustatek=-25.31 /*', $sql);

        dbQuery($sql);
        self::assertSame(
            '-25.31',
            dbOneCol('SELECT zustatek FROM uzivatele_hodnoty WHERE id_uzivatele = $0', [self::ID_UZIVATELE_S_PLATBAMI]),
        );
    }

    /**
     * @test
     *
     * @dataProvider castkyProSql
     */
    public function castkaProSqlMaTeckuADveDesetinnaMista(float $castka, string $ocekavana): void
    {
        self::assertSame($ocekavana, Finance::formatujCastkuProSql($castka));
    }

    public static function castkyProSql(): array
    {
        return [
            'haléře'                => [-25.61, '-25.61'],
            'celé koruny'           => [500.0, '500.00'],
            'tisíce bez mezery'     => [12345.6, '12345.60'],
            'zbytek plovoucí čárky' => [0.1 + 0.2, '0.30'],
            'záporná nula'          => [-0.001, '0.00'],
        ];
    }
}
