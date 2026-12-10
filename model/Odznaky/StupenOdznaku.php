<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

/**
 * Stupeň odznaku. Odznak s jediným prahem má jen zlatý stupeň.
 */
enum StupenOdznaku: string
{
    case BRONZOVY = 'bronzovy';
    case STRIBRNY = 'stribrny';
    case ZLATY = 'zlaty';

    public function getNazev(): string
    {
        return match ($this) {
            self::BRONZOVY => 'bronzový',
            self::STRIBRNY => 'stříbrný',
            self::ZLATY    => 'zlatý',
        };
    }

    /**
     * Druhý pád, do věty „do stříbrného odznaku“
     */
    public function getNazevVeDruhemPadu(): string
    {
        return match ($this) {
            self::BRONZOVY => 'bronzového',
            self::STRIBRNY => 'stříbrného',
            self::ZLATY    => 'zlatého',
        };
    }

    /**
     * 1 = bronzový, 3 = zlatý; k řazení a porovnávání
     */
    public function getPoradi(): int
    {
        return match ($this) {
            self::BRONZOVY => 1,
            self::STRIBRNY => 2,
            self::ZLATY    => 3,
        };
    }
}
