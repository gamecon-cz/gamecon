<?php

declare(strict_types=1);

namespace Gamecon\Web;

/**
 * Tvar českého slova podle počtu: 1 ročník, 2 až 4 ročníky, 0 a 5 a víc ročníků.
 */
final class TvarPodlePoctu
{
    public static function getTvar(
        int $pocet,
        string $jeden,
        string $dvaAzCtyri,
        string $petAVic,
    ): string {
        return match (true) {
            $pocet === 1               => $jeden,
            $pocet >= 2 && $pocet <= 4 => $dvaAzCtyri,
            default                    => $petAVic,
        };
    }
}
