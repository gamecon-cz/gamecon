<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Web;

use Gamecon\Web\TvarPodlePoctu;
use PHPUnit\Framework\TestCase;

class TvarPodlePoctuTest extends TestCase
{
    /**
     * @test
     *
     * @dataProvider provideTvary
     */
    public function vybereTvarPodlePoctu(
        int $pocet,
        string $ocekavany,
    ): void {
        self::assertSame($ocekavany, TvarPodlePoctu::getTvar($pocet, 'ročník', 'ročníky', 'ročníků'));
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function provideTvary(): array
    {
        return [
            'nula'         => [0, 'ročníků'],
            'jeden'        => [1, 'ročník'],
            'dva'          => [2, 'ročníky'],
            'čtyři'        => [4, 'ročníky'],
            'pět'          => [5, 'ročníků'],
            'dvacet jedna' => [21, 'ročníků'],
            'dvacet dva'   => [22, 'ročníků'],
        ];
    }
}
