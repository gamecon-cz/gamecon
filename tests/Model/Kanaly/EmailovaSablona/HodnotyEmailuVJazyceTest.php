<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Kanaly\EmailovaSablona;

use Gamecon\Aktivita\AktivitaPrezence;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\HodnotyEmailuVJazyce;
use Gamecon\Uzivatel\HromadneOdhlaseniNeplaticu;
use Gamecon\Uzivatel\PromlceniZustatku;
use PHPUnit\Framework\TestCase;

/**
 * Values that callers put into an e-mail, in the language of the e-mail. The Czech form must stay as it was.
 */
class HodnotyEmailuVJazyceTest extends TestCase
{
    /**
     * @test
     */
    public function denACasVJazyceEmailu(): void
    {
        $ctvrtek = new \DateTimeImmutable('2026-07-16 09:05:00', new \DateTimeZone('Europe/Prague'));

        self::assertSame('čtvrtek 9:05', HodnotyEmailuVJazyce::denACas($ctvrtek, Jazyk::CESTINA));
        self::assertSame('Thursday 09:05', HodnotyEmailuVJazyce::denACas($ctvrtek, Jazyk::ANGLICTINA));
    }

    /**
     * @test
     */
    public function coSeNeplaticiZrusiloCeskyZustavaJakoDriv(): void
    {
        self::assertSame(
            ['objednávky a aktivity', 'zrušit tvé objednávky Tričko, Kostka a odlásit z aktivit Hrob krále'],
            $this->coSeZrusilo('coSeZrusiloCesky', ['Tričko', 'Kostka'], ['Hrob krále']),
        );
        self::assertSame(
            ['aktivity', 'tě odlásit z aktivity Hrob, Les'],
            $this->coSeZrusilo('coSeZrusiloCesky', [], ['Hrob', 'Les']),
        );
    }

    /**
     * @test
     */
    public function coSeNeplaticiZrusiloAnglicky(): void
    {
        self::assertSame(
            ['orders and activities', 'cancel your orders T-shirt, Dice and sign you out of the activity Tomb'],
            $this->coSeZrusilo('coSeZrusiloAnglicky', ['T-shirt', 'Dice'], ['Tomb']),
        );
        self::assertSame(
            ['orders', 'cancel your order T-shirt'],
            $this->coSeZrusilo('coSeZrusiloAnglicky', ['T-shirt'], []),
        );
    }

    /**
     * @test
     */
    public function lhutaAPosledniRokyVJazyceEmailu(): void
    {
        $prezence = (new \ReflectionClass(AktivitaPrezence::class))->newInstanceWithoutConstructor();
        $hodinSlovne = new \ReflectionMethod(AktivitaPrezence::class, 'hodinSlovne');
        self::assertSame('2 hodiny', $hodinSlovne->invoke($prezence, 2, Jazyk::CESTINA));
        self::assertSame('an hour', $hodinSlovne->invoke($prezence, 1, Jazyk::ANGLICTINA));
        self::assertSame('6 hours', $hodinSlovne->invoke($prezence, 6, Jazyk::ANGLICTINA));

        $promlceni = (new \ReflectionClass(PromlceniZustatku::class))->newInstanceWithoutConstructor();
        $posledniRoky = new \ReflectionMethod(PromlceniZustatku::class, 'dejPosledniRoky');
        self::assertSame('posledních 5 let', $posledniRoky->invoke($promlceni, 5, Jazyk::CESTINA));
        self::assertSame('the last 5 years', $posledniRoky->invoke($promlceni, 5, Jazyk::ANGLICTINA));
        self::assertSame('the last year', $posledniRoky->invoke($promlceni, 1, Jazyk::ANGLICTINA));
    }

    /**
     * @param list<string> $nakupy
     * @param list<string> $aktivity
     *
     * @return array{0: string, 1: string}
     */
    private function coSeZrusilo(string $metoda, array $nakupy, array $aktivity): array
    {
        return (new \ReflectionMethod(HromadneOdhlaseniNeplaticu::class, $metoda))->invoke(null, $nakupy, $aktivity);
    }
}
