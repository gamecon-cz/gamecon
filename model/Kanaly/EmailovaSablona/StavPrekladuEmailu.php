<?php

declare(strict_types=1);

namespace Gamecon\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\StavPrekladu;

/**
 * Jestli anglické znění e-mailu ještě patří k českému: zastaralé je, když se české změnilo později. Každé uložení
 * anglického znění, i beze změny textu, se počítá jako jeho kontrola (@see EmailovaSablonaRepository::uloz()).
 */
final class StavPrekladuEmailu
{
    public static function getStav(?UlozenaEmailovaSablona $ceske, ?UlozenaEmailovaSablona $anglicke): StavPrekladu
    {
        if ($anglicke === null) {
            return StavPrekladu::CHYBI;
        }

        return $ceske?->zmenenoKdy !== null
            && $anglicke->zmenenoKdy !== null
            && $ceske->zmenenoKdy > $anglicke->zmenenoKdy
            ? StavPrekladu::ZASTARALY
            : StavPrekladu::AKTUALNI;
    }
}
