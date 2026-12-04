<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\SqlStruktura\UzivateleHodnotySqlStruktura as Sql;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Pravidla přezdívky (PravidlaPrezdivky) při registraci a úpravě údajů. Platí jen pro novou a změněnou přezdívku.
 */
class PrezdivkaPriRegistraciAUpraveTest extends AbstractTestDb
{
    private const array UDAJE = [
        Sql::EMAIL1_UZIVATELE   => 'prezdivka@example.com',
        Sql::TELEFON_UZIVATELE  => '1',
        Sql::JMENO_UZIVATELE    => 'Jan',
        Sql::PRIJMENI_UZIVATELE => 'Novák',
        Sql::LOGIN_UZIVATELE    => 'Prezdivka',
        Sql::POHLAVI            => 'm',
        'heslo'                 => 'heslo',
        'heslo_kontrola'        => 'heslo',
    ];

    public static function provideNevyhovujiciPrezdivky(): iterable
    {
        yield 'tečky' => ['...', '/písmeno nebo číslici/'];
        yield 'zavináč' => ['a@b', '/zavináč/'];
    }

    #[Test]
    #[DataProvider('provideNevyhovujiciPrezdivky')]
    public function registraceSNevyhovujiciPrezdivkouNeprojde(string $prezdivka, string $chyba): void
    {
        try {
            \Uzivatel::registruj([
                ...self::UDAJE,
                Sql::LOGIN_UZIVATELE => $prezdivka,
            ]);
            self::fail('Registrace s přezdívkou „' . $prezdivka . '“ neměla projít');
        } catch (\Chyby $chyby) {
            self::assertMatchesRegularExpression($chyba, (string) $chyby->klic(Sql::LOGIN_UZIVATELE));
        }

        self::assertNull(\Uzivatel::zEmailu(self::UDAJE[Sql::EMAIL1_UZIVATELE]), 'účet nesmí vzniknout');
    }

    #[Test]
    public function registraceSPrezdivkouSDiakritikouProjde(): void
    {
        $id = \Uzivatel::registruj([
            ...self::UDAJE,
            Sql::LOGIN_UZIVATELE => 'Fífa',
        ]);

        self::assertSame('Fífa', \Uzivatel::zId($id)->rawDb()[Sql::LOGIN_UZIVATELE]);
    }

    #[Test]
    public function staraNevyhovujiciPrezdivkaNebraniUlozeniOstatnichUdaju(): void
    {
        $u = $this->uzivatelSeStarouPrezdivkou('-');

        // formulář na webu posílá i nezměněnou přezdívku
        $u->uprav([
            Sql::LOGIN_UZIVATELE => '-',
            Sql::JMENO_UZIVATELE => 'Josef',
        ]);

        $udaje = \Uzivatel::zId($u->id())->rawDb();
        self::assertSame('-', $udaje[Sql::LOGIN_UZIVATELE]);
        self::assertSame('Josef', $udaje[Sql::JMENO_UZIVATELE]);
    }

    #[Test]
    public function staraPrezdivkaSeZavinacemNebraniUlozeniOstatnichUdaju(): void
    {
        $u = $this->uzivatelSeStarouPrezdivkou('stary@example.com');

        // mezery kolem přezdívky úprava ořízne, přezdívka se tím nemění
        $u->uprav([
            Sql::LOGIN_UZIVATELE => ' stary@example.com ',
            Sql::JMENO_UZIVATELE => 'Josef',
        ]);

        $udaje = \Uzivatel::zId($u->id())->rawDb();
        self::assertSame('stary@example.com', $udaje[Sql::LOGIN_UZIVATELE]);
        self::assertSame('Josef', $udaje[Sql::JMENO_UZIVATELE]);
    }

    public static function provideNevyhovujiciZmenyPrezdivky(): iterable
    {
        yield 'na jiné pomlčky' => ['-', '--', '/písmeno nebo číslici/'];
        yield 'z platné na tečky' => ['Drak', '...', '/písmeno nebo číslici/'];
        yield 'jen velikost písmen u staré se zavináčem' => ['stary@example.com', 'Stary@example.com', '/zavináč/'];
    }

    #[Test]
    #[DataProvider('provideNevyhovujiciZmenyPrezdivky')]
    public function zmenaNaNevyhovujiciPrezdivkuNeprojde(string $stara, string $nova, string $chyba): void
    {
        $u = $this->uzivatelSeStarouPrezdivkou($stara);

        try {
            $u->uprav([
                Sql::LOGIN_UZIVATELE => $nova,
                Sql::JMENO_UZIVATELE => 'Josef',
            ]);
            self::fail('Změna přezdívky na „' . $nova . '“ neměla projít');
        } catch (\Chyby $chyby) {
            self::assertMatchesRegularExpression($chyba, (string) $chyby->klic(Sql::LOGIN_UZIVATELE));
        }

        $udaje = \Uzivatel::zId($u->id())->rawDb();
        self::assertSame($stara, $udaje[Sql::LOGIN_UZIVATELE]);
        self::assertSame('Jan', $udaje[Sql::JMENO_UZIVATELE]);
    }

    #[Test]
    public function zmenaStareNevyhovujiciPrezdivkyNaPlatnouProjde(): void
    {
        $u = $this->uzivatelSeStarouPrezdivkou('-');

        $u->uprav([
            Sql::LOGIN_UZIVATELE => 'Fífa',
        ]);

        self::assertSame('Fífa', \Uzivatel::zId($u->id())->rawDb()[Sql::LOGIN_UZIVATELE]);
    }

    public static function provideNaPohledStejnePrezdivky(): iterable
    {
        yield 'nezlomitelná mezera na začátku' => ["\u{00A0}Drak"];
        yield 'výplň Hangul na konci' => ["Drak\u{3164}"];
        yield 'mezera nulové šířky' => ["Dr\u{200B}ak"];
    }

    #[Test]
    #[DataProvider('provideNaPohledStejnePrezdivky')]
    public function naPohledStejnaPrezdivkaJeZabrana(string $prezdivka): void
    {
        \Uzivatel::registruj([
            ...self::UDAJE,
            Sql::LOGIN_UZIVATELE  => 'Drak',
            Sql::EMAIL1_UZIVATELE => 'drak@example.com',
        ]);

        try {
            \Uzivatel::registruj([
                ...self::UDAJE,
                Sql::LOGIN_UZIVATELE => $prezdivka,
            ]);
            self::fail('Přezdívka na pohled stejná jako „Drak“ neměla projít');
        } catch (\Chyby $chyby) {
            self::assertMatchesRegularExpression('/zabraná/', (string) $chyby->klic(Sql::LOGIN_UZIVATELE));
        }
    }

    #[Test]
    public function staraPrezdivkaSNeviditelnymZnakemSeUlozenimNezmeni(): void
    {
        // dva staré účty, které by po úpravě měly stejnou přezdívku (mezeru nulové šířky kolace ignoruje, výplň Hangul ne)
        \Uzivatel::registruj([
            ...self::UDAJE,
            Sql::LOGIN_UZIVATELE  => 'Drak',
            Sql::EMAIL1_UZIVATELE => 'drak@example.com',
        ]);
        $u = $this->uzivatelSeStarouPrezdivkou("Drak\u{3164}");

        $u->uprav([
            Sql::LOGIN_UZIVATELE => "Drak\u{3164}",
            Sql::JMENO_UZIVATELE => 'Josef',
        ]);

        $udaje = \Uzivatel::zId($u->id())->rawDb();
        self::assertSame("Drak\u{3164}", $udaje[Sql::LOGIN_UZIVATELE], 'nezměněná přezdívka se nepřepíše upravenou');
        self::assertSame('Josef', $udaje[Sql::JMENO_UZIVATELE]);
    }

    #[Test]
    public function prezdivkaShodnaSeStarymEmailemBezZavinaceJeZabrana(): void
    {
        // starý účet s e-mailem bez zavináče, dnes by ho validace e-mailu nepustila
        $id = \Uzivatel::registruj([
            ...self::UDAJE,
            Sql::LOGIN_UZIVATELE  => 'stary-ucet',
            Sql::EMAIL1_UZIVATELE => 'stary@example.com',
        ]);
        \dbUpdate(Sql::UZIVATELE_HODNOTY_TABULKA, [
            Sql::EMAIL1_UZIVATELE => 'stary-email-bez-zavinace',
        ], [
            Sql::ID_UZIVATELE => $id,
        ]);

        try {
            \Uzivatel::registruj([
                ...self::UDAJE,
                Sql::LOGIN_UZIVATELE => 'stary-email-bez-zavinace',
            ]);
            self::fail('Přezdívka shodná s cizím e-mailem neměla projít');
        } catch (\Chyby $chyby) {
            self::assertMatchesRegularExpression('/zabraná/', (string) $chyby->klic(Sql::LOGIN_UZIVATELE));
        }
    }

    /**
     * Přezdívka, jakou mají staré účty a jakou dnes registrace ani úprava nepustí, se zapíše mimo validaci.
     */
    private function uzivatelSeStarouPrezdivkou(string $prezdivka): \Uzivatel
    {
        $id = \Uzivatel::registruj(self::UDAJE);
        \dbUpdate(Sql::UZIVATELE_HODNOTY_TABULKA, [
            Sql::LOGIN_UZIVATELE => $prezdivka,
        ], [
            Sql::ID_UZIVATELE => $id,
        ]);
        $u = \Uzivatel::zId($id);
        self::assertSame($prezdivka, $u->rawDb()[Sql::LOGIN_UZIVATELE]);

        return $u;
    }
}
