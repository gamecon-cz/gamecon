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
            'vše vyplněné'                      => ['Jan', 'Honza', 'Novák', 'Jan „Honza“ Novák'],
            'bez přezdívky'                     => ['Petr', null, 'Svoboda', 'Petr Svoboda'],
            'prázdná přezdívka'                 => ['Petr', '  ', 'Svoboda', 'Petr Svoboda'],
            'přezdívka s rovnými uvozovkami'    => ['Jan', '"Honza"', 'Novák', 'Jan „Honza“ Novák'],
            'přezdívka s českými uvozovkami'    => ['Jan', '„Honza“', 'Novák', 'Jan „Honza“ Novák'],
            'přezdívka s anglickými uvozovkami' => ['Jan', '“Honza”', 'Novák', 'Jan „Honza“ Novák'],
            'jen přezdívka'                     => [null, 'Honza', null, '„Honza“'],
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
