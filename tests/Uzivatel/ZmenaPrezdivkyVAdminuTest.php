<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\ZmenaPrezdivkyVAdminu;

/**
 * Přezdívka, kterou admin mění v osobních údajích na infopultu: prázdná, zabraná a nevyhovující
 * PravidlaPrezdivky neprojde, nezměněná (i stará nevyhovující) ano.
 */
class ZmenaPrezdivkyVAdminuTest extends AbstractTestDb
{
    // vkládáme jen pár sloupců uzivatele_hodnoty, ostatní NOT NULL sloupce nemají default
    protected static bool $disableStrictTransTables = true;

    private function vytvorUzivatele(string $login, string $email): \Uzivatel
    {
        dbQuery(<<<'SQL'
INSERT INTO uzivatele_hodnoty SET
    login_uzivatele = $0,
    email1_uzivatele = $1,
    jmeno_uzivatele = 'Test',
    prijmeni_uzivatele = 'Přezdívka'
SQL,
            [
                0 => $login,
                1 => $email,
            ],
        );

        return \Uzivatel::zIdUrcite(dbInsertId());
    }

    public function testNezmenenaPrezdivkaProjde(): void
    {
        $uzivatel = $this->vytvorUzivatele('test-zmena-beze-zmeny', 'test.zmena.beze.zmeny@example.org');

        self::assertFalse(ZmenaPrezdivkyVAdminu::seZmenila($uzivatel, 'test-zmena-beze-zmeny'));
        self::assertNull(ZmenaPrezdivkyVAdminu::chyba($uzivatel, 'test-zmena-beze-zmeny'));
    }

    public function testMezeryNavicNejsouZmena(): void
    {
        $uzivatel = $this->vytvorUzivatele('test  zmena   mezery', 'test.zmena.mezery@example.org');

        self::assertFalse(ZmenaPrezdivkyVAdminu::seZmenila($uzivatel, '  test zmena mezery '));
        self::assertNull(ZmenaPrezdivkyVAdminu::chyba($uzivatel, "test\tzmena mezery"));
    }

    /**
     * @dataProvider provideStaraNevyhovujiciPrezdivka
     */
    public function testStaraNevyhovujiciPrezdivkaSeNezmenenaUlozi(string $staraPrezdivka): void
    {
        $uzivatel = $this->vytvorUzivatele($staraPrezdivka, 'test.zmena.stara@example.org');

        self::assertNull(
            ZmenaPrezdivkyVAdminu::chyba($uzivatel, $staraPrezdivka),
            'se starou přezdívkou mimo pravidla jdou dál ukládat ostatní údaje',
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideStaraNevyhovujiciPrezdivka(): array
    {
        return [
            'jen pomlčka' => ['-'],
            'jen tečky'   => ['...'],
            's zavináčem' => ['test-stara@example.org'],
        ];
    }

    /**
     * @dataProvider provideNevyhovujiciNovaPrezdivka
     */
    public function testNevyhovujiciNovaPrezdivkaNeprojde(string $novaPrezdivka, string $ocekavanaChyba): void
    {
        $uzivatel = $this->vytvorUzivatele('test-zmena-nevyhovujici', 'test.zmena.nevyhovujici@example.org');

        self::assertSame($ocekavanaChyba, ZmenaPrezdivkyVAdminu::chyba($uzivatel, $novaPrezdivka));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideNevyhovujiciNovaPrezdivka(): array
    {
        return [
            'prázdná'      => ['', ZmenaPrezdivkyVAdminu::PRAZDNA],
            'jen mezery'   => ['   ', ZmenaPrezdivkyVAdminu::PRAZDNA],
            'jen pomlčky'  => ['---', 'Přezdívka musí obsahovat aspoň jedno písmeno nebo číslici.'],
            'jen tečky'    => [' . . ', 'Přezdívka musí obsahovat aspoň jedno písmeno nebo číslici.'],
            'se zavináčem' => ['jan@novak', 'Přezdívka nesmí obsahovat zavináč, ať se nedá splést s e-mailem.'],
        ];
    }

    public function testStaraNevyhovujiciPrezdivkaZmenenaNaJinouNevyhovujiciNeprojde(): void
    {
        $uzivatel = $this->vytvorUzivatele('-', 'test.zmena.pomlcka@example.org');

        self::assertSame(
            'Přezdívka musí obsahovat aspoň jedno písmeno nebo číslici.',
            ZmenaPrezdivkyVAdminu::chyba($uzivatel, '--'),
        );
    }

    public function testPrezdivkaJinehoUzivateleJeZabrana(): void
    {
        $drzitel = $this->vytvorUzivatele('test-zmena-zabrana', 'test.zmena.drzitel@example.org');
        $uzivatel = $this->vytvorUzivatele('test-zmena-zadatel', 'test.zmena.zadatel@example.org');

        self::assertSame(
            sprintf('Přezdívka už je zabraná, má ji Test Přezdívka (ID %d).', $drzitel->id()),
            ZmenaPrezdivkyVAdminu::chyba($uzivatel, ' test-zmena-zabrana '),
        );
        self::assertSame(
            sprintf('Přezdívka už je zabraná, má ji Test Přezdívka (ID %d).', $drzitel->id()),
            ZmenaPrezdivkyVAdminu::chyba($uzivatel, 'TEST-ZMENA-ZABRANA'),
            'unikátní klíč přezdívky nerozlišuje velikost písmen, kontrola také ne',
        );
    }

    public function testZmenaJenVelikostiPismenVlastniPrezdivkyProjde(): void
    {
        $uzivatel = $this->vytvorUzivatele('test-zmena-velikost', 'test.zmena.velikost@example.org');

        self::assertTrue(ZmenaPrezdivkyVAdminu::seZmenila($uzivatel, 'Test-Zmena-Velikost'));
        self::assertNull(ZmenaPrezdivkyVAdminu::chyba($uzivatel, 'Test-Zmena-Velikost'));
    }

    public function testVolnaVyhovujiciPrezdivkaProjde(): void
    {
        $uzivatel = $this->vytvorUzivatele('test-zmena-volna', 'test.zmena.volna@example.org');

        self::assertNull(ZmenaPrezdivkyVAdminu::chyba($uzivatel, 'Žluťoučký kůň 42'));
    }

    public function testNormalizaceOrizneASlouciMezery(): void
    {
        self::assertSame('a b c', ZmenaPrezdivkyVAdminu::normalizuj("  a \t b\n  c "));
    }
}
