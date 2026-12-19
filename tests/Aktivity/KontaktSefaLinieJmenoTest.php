<?php

declare(strict_types=1);

namespace Gamecon\Tests\Aktivity;

use Gamecon\Aktivita\KontaktSefaLinie;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KontaktSefaLinieJmenoTest extends TestCase
{
    /**
     * @return array<string, array{string|null, string|null, string|null, string|null}>
     */
    public static function provideJmena(): array
    {
        return [
            'vše vyplněné'                      => ['Karel', 'Shako', 'Nejedlík', 'Karel „Shako“ Nejedlík'],
            'bez přezdívky'                     => ['Jindřich', null, 'Mašek', 'Jindřich Mašek'],
            'prázdná přezdívka'                 => ['Jindřich', '  ', 'Mašek', 'Jindřich Mašek'],
            'přezdívka s rovnými uvozovkami'    => ['Karel', '"Shako"', 'Nejedlík', 'Karel „Shako“ Nejedlík'],
            'přezdívka s českými uvozovkami'    => ['Karel', '„Shako“', 'Nejedlík', 'Karel „Shako“ Nejedlík'],
            'přezdívka s anglickými uvozovkami' => ['Karel', '“Shako”', 'Nejedlík', 'Karel „Shako“ Nejedlík'],
            'jen přezdívka'                     => [null, 'Shako', null, '„Shako“'],
            'nic'                               => [null, null, null, null],
            'jen uvozovky'                      => ['', '""', '', null],
        ];
    }

    #[DataProvider('provideJmena')]
    public function testSlozJmeno(?string $jmeno, ?string $prezdivka, ?string $prijmeni, ?string $ocekavane): void
    {
        self::assertSame($ocekavane, KontaktSefaLinie::slozJmeno($jmeno, $prezdivka, $prijmeni));
    }

    public function testOcistiPrezdivkuNechaPismenaNaKraji(): void
    {
        // trim() po bajtech by z vícebajtových písmen na kraji ukousl kus, uvozovky jsou taky vícebajtové
        self::assertSame('Ānežka Ž', KontaktSefaLinie::ocistiPrezdivku(' „Ānežka Ž“ '));
    }
}
