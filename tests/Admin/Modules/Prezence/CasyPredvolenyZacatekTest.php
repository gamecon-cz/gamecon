<?php

declare(strict_types=1);

namespace Gamecon\Tests\Admin\Modules\Prezence;

use Gamecon\Cas\DateTimeCz;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../admin/scripts/modules/prezence/_casy.php';

class CasyPredvolenyZacatekTest extends TestCase
{
    /**
     * @dataProvider provideCasy
     */
    public function testPredvoliZacatekPodleAktualnihoCasu(string $ted, bool $pred, ?string $ocekavanyZacatek): void
    {
        $zacatky = array_map(
            static fn (string $zacatek): DateTimeCz => new DateTimeCz($zacatek),
            ['2026-07-23 13:00', '2026-07-23 14:00', '2026-07-23 14:15', '2026-07-23 15:00', '2026-07-24 09:00'],
        );

        self::assertSame(
            $ocekavanyZacatek,
            _casyPredvolenyZacatek($zacatky, new DateTimeCz($ted), $pred)?->format('Y-m-d H:i'),
        );
    }

    /**
     * @return array<string, array{string, bool, string|null}>
     */
    public static function provideCasy(): array
    {
        return [
            'právě běžící hodina'                     => ['2026-07-23 14:10', true, '2026-07-23 14:00'],
            'začátek na čtvrthodině, který už nastal' => ['2026-07-23 14:20', true, '2026-07-23 14:15'],
            'přesně v čase začátku'                   => ['2026-07-23 15:00', true, '2026-07-23 15:00'],
            'v noci poslední večerní začátek'         => ['2026-07-24 02:00', true, '2026-07-23 15:00'],
            'před prvním začátkem první začátek'      => ['2026-07-23 08:00', true, '2026-07-23 13:00'],
            'nejbližší celá hodina'                   => ['2026-07-23 13:50', false, '2026-07-23 14:00'],
            'nejbližší celá hodina po čtvrthodině'    => ['2026-07-23 14:20', false, '2026-07-23 15:00'],
        ];
    }

    public function testBezZacatkuNepredvoliNic(): void
    {
        self::assertNull(_casyPredvolenyZacatek([], new DateTimeCz('2026-07-23 14:10'), true));
    }
}
