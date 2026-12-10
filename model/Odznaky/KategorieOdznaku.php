<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

enum KategorieOdznaku: string
{
    case UCAST = 'ucast';
    case HRANI = 'hrani';
    case OBJEVOVANI = 'objevovani';
    case LINIE = 'linie';
    case VYPRAVENI = 'vypraveni';

    public function getNazev(): string
    {
        return match ($this) {
            self::UCAST      => 'Roky na GameConu',
            self::HRANI      => 'Hraní',
            self::OBJEVOVANI => 'Objevování',
            self::LINIE      => 'Programové linie',
            self::VYPRAVENI  => 'Vyprávění',
        };
    }
}
