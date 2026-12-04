<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Uzivatel\PravidlaPrezdivky;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PravidlaPrezdivkyTest extends TestCase
{
    public static function provideVyhovujiciPrezdivky(): iterable
    {
        yield 'písmena' => ['Drak'];
        yield 'písmena s diakritikou' => ['Fífa'];
        yield 'jen diakritika' => ['Žluťoučký kůň'];
        yield 'jen číslice' => ['123'];
        yield 'písmeno mezi interpunkcí' => ['-x-'];
        yield 'jiné písmo' => ['Дракон'];
        yield 'emoji s písmenem' => ['🐉 drak'];
    }

    #[Test]
    #[DataProvider('provideVyhovujiciPrezdivky')]
    public function vyhovujiciPrezdivkaNemaChybu(string $prezdivka): void
    {
        self::assertNull(PravidlaPrezdivky::chybaFormatu($prezdivka));
    }

    public static function provideBezPismeneACislice(): iterable
    {
        yield 'pomlčka' => ['-'];
        yield 'tečky' => ['...'];
        yield 'interpunkce' => ['-_.,!?'];
        yield 'mezera' => [' '];
        yield 'jen emoji' => ['🐉🎲'];
    }

    #[Test]
    #[DataProvider('provideBezPismeneACislice')]
    public function prezdivkaBezPismeneACisliceNeprojde(string $prezdivka): void
    {
        self::assertSame(
            'přezdívka musí obsahovat aspoň jedno písmeno nebo číslici',
            PravidlaPrezdivky::chybaFormatu($prezdivka),
        );
    }

    public static function provideSeZavinacem(): iterable
    {
        yield 'e-mail' => ['drak@example.com'];
        yield 'zavináč uprostřed' => ['a@b'];
        yield 'jen zavináč' => ['@'];
        yield 'plnošířkový zavináč' => ["jan\u{FF20}example.com"];
        yield 'malý zavináč' => ["jan\u{FE6B}example.com"];
    }

    #[Test]
    #[DataProvider('provideSeZavinacem')]
    public function prezdivkaSeZavinacemNeprojde(string $prezdivka): void
    {
        self::assertSame(
            'přezdívka nesmí obsahovat zavináč, ať se nedá splést s e-mailem',
            PravidlaPrezdivky::chybaFormatu($prezdivka),
        );
    }

    public static function provideUpravy(): iterable
    {
        yield 'mezery kolem a uvnitř' => ["  Zlý \t  drak ", 'Zlý drak'];
        yield 'nezlomitelná mezera na začátku' => ["\u{00A0}Drak", 'Drak'];
        yield 'em mezera uvnitř' => ["Zlý\u{2003}drak", 'Zlý drak'];
        yield 'výplň Hangul na konci' => ["Drak\u{3164}", 'Drak'];
        yield 'mezera nulové šířky uvnitř' => ["Dr\u{200B}ak", 'Drak'];
        yield 'měkký spojovník' => ["Dr\u{00AD}ak", 'Drak'];
        yield 'řízení směru textu' => ["\u{202E}Drak", 'Drak'];
        yield 'jen výplň Hangul' => ["\u{3164}", ''];
        yield 'prázdný znak Braillova písma' => ["\u{2800}", ''];
        yield 'variation selector 17' => ["Drak\u{E0100}", 'Drak'];
        yield 'khmerská neviditelná samohláska' => ["Drak\u{17B4}", 'Drak'];
        yield 'arabská značka písmene' => ["\u{061C}Drak", 'Drak'];
        yield 'izolát směru textu' => ["\u{2066}Drak\u{2069}", 'Drak'];
        yield 'tag' => ["Drak\u{E0041}", 'Drak'];
        yield 'perština se spojovačem zůstane' => ["\u{0645}\u{06CC}\u{200C}\u{062E}\u{0648}\u{0627}\u{0647}\u{0645}", "\u{0645}\u{06CC}\u{200C}\u{062E}\u{0648}\u{0627}\u{0647}\u{0645}"];
        yield 'složené emoji zůstane' => ["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} drak", "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} drak"];
        yield 'emoji jako obrázek zůstane' => ["\u{2764}\u{FE0F} drak", "\u{2764}\u{FE0F} drak"];
        yield 'neplatné UTF-8' => ["Dr\xFFak", ''];
    }

    #[Test]
    #[DataProvider('provideUpravy')]
    public function normalizujOdstraniMezeryANeviditelneZnaky(string $prezdivka, string $ocekavana): void
    {
        self::assertSame($ocekavana, PravidlaPrezdivky::normalizuj($prezdivka));
    }

    #[Test]
    public function prezdivkaDelsiNezSloupecNeprojde(): void
    {
        self::assertNull(PravidlaPrezdivky::chybaFormatu(str_repeat('ž', PravidlaPrezdivky::MAX_DELKA)), 'znaky, ne bajty');
        self::assertSame(
            'přezdívka může mít nejvýš 255 znaků',
            PravidlaPrezdivky::chybaFormatu(str_repeat('ž', PravidlaPrezdivky::MAX_DELKA + 1)),
        );
    }
}
