<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\XTemplate\XTemplate;

class VanocniVzhled
{
    /** From the 1st of December to Three Kings (6 January), when Czech Christmas ends. */
    public static function isVanocniCas(\DateTimeInterface $kdy): bool
    {
        $mesic = (int) $kdy->format('n');

        return $mesic === 12
            || ($mesic === 1 && (int) $kdy->format('j') <= 6);
    }

    public static function vypisDoSablony(XTemplate $sablona, \DateTimeInterface $kdy): void
    {
        if (! self::isVanocniCas($kdy)) {
            return;
        }
        $sablona->assign('tridaVanoc', 'gchlavicka-vanoce');
        $sablona->parse('titulka.vanoceHlavicka');
        $sablona->parse('titulka.vanoceSnih');
    }
}
